/**
 * Enregistrement du service worker (docs/12-pwa-reseau.md R146, R147). Production
 * seulement : en développement, Vite sert des modules non versionnés.
 *
 * @param entryUrl import.meta.url du fichier d'entrée : son nom change à chaque build,
 *                 ce qui déclenche l'installation du nouveau service worker.
 */
export function registerServiceWorker(app: 'client' | 'pro', scope: string, entryUrl: string): void {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return;
    const version = new URL(entryUrl).pathname.split('/').pop() ?? 'dev';
    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register(`/sw.js?app=${app}&v=${encodeURIComponent(version)}`, { scope })
            .catch((error: unknown) => console.warn('Service worker non enregistré :', error));
    });
}
