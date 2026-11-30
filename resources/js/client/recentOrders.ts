/**
 * Commandes récentes de cet appareil (docs/12-pwa-reseau.md R150) : le lien de suivi
 * de chaque commande passée est gardé 24 heures, pour la retrouver depuis « /q ».
 */
export interface RecentOrder {
    number: string;
    trackingToken: string;
    establishment: string;
    at: string;
}

const KEY = 'sgdc.recent-orders';
const TTL_MS = 24 * 60 * 60 * 1000;
const MAX = 10;

export function recentOrders(storage: Storage = localStorage, now: Date = new Date()): RecentOrder[] {
    try {
        const raw = JSON.parse(storage.getItem(KEY) ?? '[]') as RecentOrder[];
        return Array.isArray(raw)
            ? raw.filter((o) => typeof o.trackingToken === 'string' && now.getTime() - Date.parse(o.at) < TTL_MS)
            : [];
    } catch {
        return [];
    }
}

export function rememberOrder(
    order: Omit<RecentOrder, 'at'>,
    storage: Storage = localStorage,
    now: Date = new Date(),
): void {
    const others = recentOrders(storage, now).filter((o) => o.trackingToken !== order.trackingToken);
    storage.setItem(KEY, JSON.stringify([{ ...order, at: now.toISOString() }, ...others].slice(0, MAX)));
}
