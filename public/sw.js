/*
 * Service worker des applications client et pro (cahier §12.2, niveau A ;
 * docs/12-pwa-reseau.md R146 à R156).
 *
 * Enregistré deux fois : « /sw.js?app=client&v=… » (portée /) et « /sw.js?app=pro&v=… »
 * (portée /pro/). « v » est le nom du fichier d'entrée du build, qui change à chaque
 * déploiement : le navigateur installe alors le nouveau service worker (R147).
 *
 * Il ne met JAMAIS en cache ni ne rejoue une requête qui modifie des données :
 * commande, paiement, action du personnel (R152, R154). Seules les lectures listées
 * ci-dessous sont servies hors ligne, et elles sont signalées comme anciennes.
 */
'use strict';

const PARAMS = new URL(self.location.href).searchParams;
const APP = PARAMS.get('app') === 'pro' ? 'pro' : 'client';
const VERSION = PARAMS.get('v') || 'dev';
const ENTRY = `resources/js/${APP}/main.ts`;
const SHELL_URL = APP === 'pro' ? '/pro/' : '/q';
const SHELL_PREFIX = `sgdc-${APP}-shell-`;
const DATA_CACHE = `sgdc-${APP}-data-v1`;
const MEDIA_CACHE = `sgdc-${APP}-media-v1`;
const MEDIA_LIMIT = 60;
const NAVIGATION_TIMEOUT_MS = 4000;
const DATA_TIMEOUT_MS = 6000;

/** R147 : fichiers d'une entrée du manifeste Vite, imports et pages chargées à la demande compris. */
function collect(manifest, key, seen = new Set()) {
    const chunk = manifest[key];
    if (!chunk || seen.has(key)) return [];
    seen.add(key);
    const files = [chunk.file, ...(chunk.css ?? []), ...(chunk.assets ?? [])];
    for (const child of [...(chunk.imports ?? []), ...(chunk.dynamicImports ?? [])]) {
        files.push(...collect(manifest, child, seen));
    }
    return files;
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const response = await fetch('/build/manifest.json', { cache: 'no-store' });
            const manifest = await response.json();
            const entry = manifest[ENTRY];
            if (!entry) throw new Error(`Entrée ${ENTRY} absente du manifeste.`);
            const cache = await caches.open(SHELL_PREFIX + VERSION);
            const files = [...new Set(collect(manifest, ENTRY))].map((file) => `/build/${file}`);
            await cache.addAll(files);
            // La coquille n'a besoin d'aucune session : elle est demandée SANS cookie. Sinon, la
            // réponse pouvait ramener l'ancien cookie de session pendant une connexion en cours
            // et déconnecter l'utilisateur (docs/12 §4).
            const shell = await fetch(SHELL_URL, { credentials: 'omit', cache: 'no-store' });
            if (!shell.ok) throw new Error(`Coquille ${SHELL_URL} indisponible (${shell.status}).`);
            await cache.put(SHELL_URL, shell);
            await self.skipWaiting();
        })(),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            // Un nouveau build remplace l'ancienne coquille (R147).
            const old = (await caches.keys()).filter((name) => name.startsWith(SHELL_PREFIX) && name !== SHELL_PREFIX + VERSION);
            await Promise.all(old.map((name) => caches.delete(name)));
            await self.clients.claim();
        })(),
    );
});

function withTimeout(promise, ms) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('timeout')), ms);
        promise.then(
            (value) => {
                clearTimeout(timer);
                resolve(value);
            },
            (error) => {
                clearTimeout(timer);
                reject(error);
            },
        );
    });
}

function shellCache() {
    return caches.open(SHELL_PREFIX + VERSION);
}

/** R148 : réseau d'abord ; sans réponse, la coquille en cache. */
async function navigate(request) {
    try {
        return await withTimeout(fetch(request), NAVIGATION_TIMEOUT_MS);
    } catch (error) {
        const shell = await (await shellCache()).match(SHELL_URL);
        if (shell) return shell;
        throw error;
    }
}

/** Ressources versionnées par Vite : immuables, donc servies depuis le cache. */
async function asset(request) {
    const cached = await caches.match(request);
    if (cached) return cached;
    const response = await fetch(request);
    if (response.ok) {
        await (await shellCache()).put(request, response.clone());
    }
    return response;
}

/** Jeton de QR Code de la page qui fait la requête (R149 : un menu par table). */
async function tableToken(clientId) {
    const client = clientId ? await self.clients.get(clientId) : null;
    const match = client ? /^\/q\/([A-Za-z0-9_-]{16,128})/.exec(new URL(client.url).pathname) : null;
    return match ? match[1] : null;
}

/**
 * R149, R150 : réseau d'abord ; hors ligne, la dernière réponse reçue, marquée de son
 * heure (meta.offline_cached_at) pour que l'écran l'annonce.
 */
async function data(request, cacheKey) {
    const cache = await caches.open(DATA_CACHE);
    try {
        const response = await withTimeout(fetch(request), DATA_TIMEOUT_MS);
        if (response.ok && cacheKey) {
            const body = await response.clone().text();
            await cache.put(
                cacheKey,
                new Response(body, {
                    headers: { 'Content-Type': 'application/json', 'X-SGDC-Cached-At': new Date().toISOString() },
                }),
            );
        }
        return response;
    } catch (error) {
        const cached = cacheKey ? await cache.match(cacheKey) : undefined;
        if (!cached) throw error;
        const payload = await cached.json();
        payload.meta = { ...(payload.meta ?? {}), offline_cached_at: cached.headers.get('X-SGDC-Cached-At') };
        return new Response(JSON.stringify(payload), { headers: { 'Content-Type': 'application/json' } });
    }
}

/** Photos déjà vues (R149), dans la limite de MEDIA_LIMIT. */
async function media(request) {
    const cache = await caches.open(MEDIA_CACHE);
    const cached = await cache.match(request);
    if (cached) return cached;
    const response = await fetch(request);
    if (response.ok) {
        await cache.put(request, response.clone());
        const keys = await cache.keys();
        await Promise.all(keys.slice(0, Math.max(0, keys.length - MEDIA_LIMIT)).map((key) => cache.delete(key)));
    }
    return response;
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    // R152 : seules les lectures sont concernées ; tout le reste va au réseau, sans exception.
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    const path = url.pathname;
    const clientPages = path === '/q' || path.startsWith('/q/') || path.startsWith('/o/');
    const proPages = path === '/pro' || path.startsWith('/pro/');

    if (request.mode === 'navigate') {
        if ((APP === 'client' && clientPages) || (APP === 'pro' && proPages)) event.respondWith(navigate(request));
        return;
    }

    if (path.startsWith('/build/assets/')) {
        event.respondWith(asset(request));
        return;
    }

    // L'espace pro ne met aucune donnée en cache (R152).
    if (APP !== 'client') return;

    if (path.startsWith('/media/')) {
        event.respondWith(media(request));
        return;
    }

    if (path === '/api/v1/public/menu' || path === '/api/v1/public/my-orders') {
        event.respondWith(
            tableToken(event.clientId).then((token) => data(request, token ? `${path}?table=${token}` : null)),
        );
        return;
    }

    if (/^\/api\/v1\/public\/orders\/[A-Za-z0-9_-]{43}$/.test(path)) {
        event.respondWith(data(request, path));
    }
});
