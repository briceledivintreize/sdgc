import { describe, expect, it } from 'vitest';
import { recentOrders, rememberOrder } from './recentOrders';

describe('commandes récentes de l’appareil (R150)', () => {
    it('garde les liens de suivi 24 heures, sans doublon, du plus récent au plus ancien', () => {
        localStorage.clear();
        const t0 = new Date('2026-11-30T20:00:00Z');
        rememberOrder({ number: '001', trackingToken: 'a', establishment: 'Le Baobab' }, localStorage, t0);
        rememberOrder({ number: '002', trackingToken: 'b', establishment: 'Le Baobab' }, localStorage, t0);
        rememberOrder({ number: '001', trackingToken: 'a', establishment: 'Le Baobab' }, localStorage, t0);

        expect(recentOrders(localStorage, t0).map((o) => o.number)).toEqual(['001', '002']);
        expect(recentOrders(localStorage, new Date('2026-12-01T21:00:00Z'))).toEqual([]);
    });

    it('ignore un stockage corrompu', () => {
        localStorage.setItem('sgdc.recent-orders', 'pas du json');
        expect(recentOrders()).toEqual([]);
    });
});
