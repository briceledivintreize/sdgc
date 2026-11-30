import { onBeforeUnmount, onMounted, readonly, ref, type Ref } from 'vue';

/**
 * Temps réel des écrans (cahier §7.4, §8.1, §8.2, §15.3 ; docs/09 R99 à R103).
 *
 * Principe : « l'écran fait foi, pas la notification ». Un événement reçu ne
 * transporte que le type, le statut et la version ; il déclenche un rechargement par
 * l'API. À chaque (re)connexion, l'écran recharge tout. Sans temps réel (non
 * configuré, refusé ou bloqué par le réseau), l'écran s'actualise périodiquement et
 * l'annonce.
 */

export interface RealtimeConfig {
    key: string;
    host: string;
    port: number;
    scheme: 'http' | 'https';
}

/** live : en direct ; reconnecting : reconnexion ; offline : hors ligne ; polling : actualisation périodique. */
export type LiveState = 'live' | 'reconnecting' | 'offline' | 'polling';

export type ChannelAuthorizer = (channelName: string, socketId: string) => Promise<{ auth: string }>;

export const FALLBACK_REFRESH_MS = 15_000;
export const LIVE_SAFETY_REFRESH_MS = 60_000;

/** Paramètres publics posés par le serveur dans la page (jamais de secret). */
export function readRealtimeConfig(doc: Document = document): RealtimeConfig | null {
    const content = doc.querySelector('meta[name="sgdc-realtime"]')?.getAttribute('content');
    if (!content) return null;
    try {
        const raw = JSON.parse(content) as Partial<RealtimeConfig>;
        if (typeof raw.key !== 'string' || typeof raw.host !== 'string' || typeof raw.port !== 'number') return null;
        return { key: raw.key, host: raw.host, port: raw.port, scheme: raw.scheme === 'http' ? 'http' : 'https' };
    } catch {
        return null;
    }
}

/** États de pusher-js → état affiché (R102). */
export function liveStateFor(pusherState: string, browserOnline: boolean): LiveState {
    // Sans réseau, une connexion « encore ouverte » ne prouve rien : on l'annonce hors ligne.
    if (!browserOnline) return 'offline';
    if (pusherState === 'connected') return 'live';
    if (pusherState === 'failed') return 'polling';
    if (pusherState === 'disconnected') return 'offline';
    return 'reconnecting';
}

/** Délai avant la prochaine resynchronisation de sécurité. */
export function refreshDelayFor(state: LiveState): number {
    return state === 'live' ? LIVE_SAFETY_REFRESH_MS : FALLBACK_REFRESH_MS;
}

interface PusherConnection {
    state: string;
    bind(event: string, callback: (change: { current: string }) => void): void;
    unbind(event: string, callback: (change: { current: string }) => void): void;
}

interface PusherChannelLike {
    bind(event: string, callback: (data: unknown) => void): void;
    unbind(event: string, callback: (data: unknown) => void): void;
}

interface PusherClient {
    connection: PusherConnection;
    subscribe(name: string): PusherChannelLike;
    unsubscribe(name: string): void;
    disconnect(): void;
}

/**
 * Client chargé à la demande : le code WebSocket n'alourdit pas le premier chargement
 * (§18). pusher-js parle le protocole de Reverb.
 */
async function createClient(config: RealtimeConfig, authorize: ChannelAuthorizer): Promise<PusherClient> {
    const { default: Pusher } = await import('pusher-js');
    const tls = config.scheme === 'https';

    return new Pusher(config.key, {
        cluster: '',
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: tls,
        enabledTransports: tls ? ['wss'] : ['ws'],
        disableStats: true,
        channelAuthorization: {
            endpoint: '',
            transport: 'ajax',
            customHandler: ({ channelName, socketId }, callback) => {
                authorize(channelName, socketId)
                    .then((data) => callback(null, data))
                    .catch((error: unknown) =>
                        callback(error instanceof Error ? error : new Error(String(error)), null),
                    );
            },
        },
    }) as unknown as PusherClient;
}

/**
 * Une seule connexion WebSocket par manière de s'autoriser (session du personnel,
 * jeton de suivi…) : la cloche des notifications et l'écran ouvert la partagent.
 */
interface SharedClient {
    client: Promise<PusherClient>;
    refs: number;
    channels: Map<string, number>;
}

const sharedClients = new Map<ChannelAuthorizer, SharedClient>();

function acquireClient(config: RealtimeConfig, authorize: ChannelAuthorizer): SharedClient {
    let shared = sharedClients.get(authorize);
    if (!shared) {
        shared = { client: createClient(config, authorize), refs: 0, channels: new Map() };
        sharedClients.set(authorize, shared);
        shared.client.catch(() => sharedClients.delete(authorize));
    }
    shared.refs++;
    return shared;
}

function releaseClient(authorize: ChannelAuthorizer): void {
    const shared = sharedClients.get(authorize);
    if (!shared) return;
    shared.refs--;
    if (shared.refs <= 0) {
        sharedClients.delete(authorize);
        void shared.client.then((c) => c.disconnect()).catch(() => undefined);
    }
}

export interface LiveChannelOptions {
    /** Nom du canal privé, sans le préfixe « private- » ; null tant qu'il n'est pas connu. */
    channel: () => string | null;
    /** Événements écoutés (cahier §15.3). */
    events: readonly string[];
    authorize: ChannelAuthorizer;
    /** Rechargement complet par l'API ; renvoie true en cas de succès. */
    resync: () => Promise<boolean>;
    /** Appelé à chaque événement reçu, après la resynchronisation qu'il déclenche. */
    onEvent?: (name: string) => void;
    config?: RealtimeConfig | null;
}

export interface LiveChannel {
    state: Readonly<Ref<LiveState>>;
    lastSyncedAt: Readonly<Ref<Date | null>>;
    refresh: () => Promise<void>;
}

/** Abonnement à un canal privé, avec indicateur de connexion et repli périodique. */
export function useLiveChannel(options: LiveChannelOptions): LiveChannel {
    const config = options.config === undefined ? readRealtimeConfig() : options.config;
    const state = ref<LiveState>(config ? 'reconnecting' : 'polling');
    const lastSyncedAt = ref<Date | null>(null);
    let client: PusherClient | null = null;
    let shared: SharedClient | null = null;
    let subscribed: string | null = null;
    let boundChannel: PusherChannelLike | null = null;
    const handlers = new Map<string, (data: unknown) => void>();
    const onState = ({ current }: { current: string }) => setState(liveStateFor(current, navigator.onLine));
    let timer: ReturnType<typeof setTimeout> | undefined;
    let stopped = false;
    let syncing: Promise<void> | null = null;

    async function refresh(): Promise<void> {
        // Une seule resynchronisation à la fois : les événements en rafale ne multiplient pas les requêtes.
        syncing ??= (async () => {
            try {
                if (await options.resync()) lastSyncedAt.value = new Date();
            } finally {
                syncing = null;
            }
        })();
        return syncing;
    }

    function schedule(): void {
        clearTimeout(timer);
        if (stopped) return;
        timer = setTimeout(() => {
            if (document.visibilityState === 'visible' || state.value !== 'live') void refresh();
            schedule();
        }, refreshDelayFor(state.value));
    }

    function setState(next: LiveState): void {
        const wasLive = state.value === 'live';
        state.value = next;
        // R102 : resynchronisation complète à chaque (re)connexion.
        if (next === 'live' && !wasLive) void refresh();
        schedule();
    }

    function unsubscribe(): void {
        if (!client || !shared || !subscribed || !boundChannel) return;
        for (const [event, handler] of handlers) boundChannel.unbind(event, handler);
        handlers.clear();
        const key = `private-${subscribed}`;
        const count = (shared.channels.get(key) ?? 1) - 1;
        if (count <= 0) {
            shared.channels.delete(key);
            client.unsubscribe(key);
        } else {
            shared.channels.set(key, count);
        }
        subscribed = null;
        boundChannel = null;
    }

    function subscribe(): void {
        const name = options.channel();
        if (!client || !shared || !name || subscribed === name) return;
        unsubscribe();
        subscribed = name;
        const key = `private-${name}`;
        shared.channels.set(key, (shared.channels.get(key) ?? 0) + 1);
        const channel = client.subscribe(key);
        boundChannel = channel;
        const onError = () => {
            // Canal refusé (droits retirés…) : repli honnête sur l'actualisation périodique.
            setState('polling');
        };
        handlers.set('pusher:subscription_error', onError);
        channel.bind('pusher:subscription_error', onError);
        for (const event of options.events) {
            const handler = () => {
                void refresh().then(() => options.onEvent?.(event));
            };
            handlers.set(event, handler);
            channel.bind(event, handler);
        }
    }

    const onNetwork = () => {
        if (client) setState(liveStateFor(client.connection.state, navigator.onLine));
        void refresh();
    };

    onMounted(async () => {
        window.addEventListener('online', onNetwork);
        window.addEventListener('offline', onNetwork);
        await refresh();
        schedule();
        if (!config) return;

        shared = acquireClient(config, options.authorize);
        try {
            client = await shared.client;
        } catch {
            releaseClient(options.authorize);
            shared = null;
            setState('polling');
            return;
        }
        if (stopped) return;
        client.connection.bind('state_change', onState);
        // Client partagé déjà connecté : pas de changement d'état à attendre.
        setState(liveStateFor(client.connection.state, navigator.onLine));
        subscribe();
    });

    onBeforeUnmount(() => {
        stopped = true;
        clearTimeout(timer);
        window.removeEventListener('online', onNetwork);
        window.removeEventListener('offline', onNetwork);
        unsubscribe();
        client?.connection.unbind('state_change', onState);
        if (shared) releaseClient(options.authorize);
    });

    return {
        state: readonly(state),
        lastSyncedAt: readonly(lastSyncedAt),
        refresh: async () => {
            await refresh();
            subscribe();
        },
    };
}
