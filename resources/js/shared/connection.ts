import { onBeforeUnmount, onMounted, readonly, ref } from 'vue';
import { apiFetch } from './api';

/**
 * État de connexion affiché en permanence dans les interfaces (cahier §7.4 :
 * « afficher clairement l'état de connexion et les dernières données synchronisées »).
 *
 *  - online   : le serveur répond ;
 *  - degraded : l'appareil a un réseau mais le serveur ne répond pas ;
 *  - offline  : l'appareil n'a aucun réseau.
 */
export type ConnectionState = 'online' | 'degraded' | 'offline';

export interface SystemStatus {
    status: 'ok';
    api_version: string;
    node_role: 'cloud' | 'edge';
    server_time: string;
}

export interface ConnectionProbe {
    isBrowserOnline: () => boolean;
    fetchStatus: () => Promise<SystemStatus>;
    now: () => Date;
}

const defaultProbe: ConnectionProbe = {
    isBrowserOnline: () => navigator.onLine,
    fetchStatus: () => apiFetch<SystemStatus>('/system/status', { timeoutMs: 5_000 }),
    now: () => new Date(),
};

/** Logique pure, testable sans composant. */
export function createConnectionMonitor(probe: ConnectionProbe = defaultProbe) {
    const state = ref<ConnectionState>(probe.isBrowserOnline() ? 'online' : 'offline');
    const nodeRole = ref<SystemStatus['node_role'] | null>(null);
    const lastContactAt = ref<Date | null>(null);

    async function check(): Promise<ConnectionState> {
        if (!probe.isBrowserOnline()) {
            state.value = 'offline';
            return state.value;
        }

        try {
            const status = await probe.fetchStatus();
            nodeRole.value = status.node_role;
            lastContactAt.value = probe.now();
            state.value = 'online';
        } catch {
            state.value = 'degraded';
        }

        return state.value;
    }

    return {
        state: readonly(state),
        nodeRole: readonly(nodeRole),
        lastContactAt: readonly(lastContactAt),
        check,
    };
}

/** Composable : vérifie au montage, à chaque changement réseau, puis périodiquement. */
export function useConnectionStatus(intervalMs = 30_000) {
    const monitor = createConnectionMonitor();
    let timer: ReturnType<typeof setInterval> | undefined;

    const onChange = () => void monitor.check();
    const onVisibility = () => {
        if (document.visibilityState === 'visible') void monitor.check();
    };

    onMounted(() => {
        void monitor.check();
        window.addEventListener('online', onChange);
        window.addEventListener('offline', onChange);
        document.addEventListener('visibilitychange', onVisibility);
        timer = setInterval(() => {
            if (document.visibilityState === 'visible') void monitor.check();
        }, intervalMs);
    });

    onBeforeUnmount(() => {
        window.removeEventListener('online', onChange);
        window.removeEventListener('offline', onChange);
        document.removeEventListener('visibilitychange', onVisibility);
        clearInterval(timer);
    });

    return monitor;
}
