import { describe, expect, it } from 'vitest';
import { clockSkewMs, formatReport, isConnectionEstablished, median, realtimeSocketUrl } from './diagnostics';

describe('diagnostic réseau du prototype Edge (docs/16 R194)', () => {
    it('calcule la médiane des temps de réponse', () => {
        expect(median([])).toBeNull();
        expect(median([40])).toBe(40);
        expect(median([90, 10, 30])).toBe(30);
        expect(median([10, 20, 31, 41])).toBe(26);
    });

    it('mesure l’écart d’horloge au milieu de l’aller-retour', () => {
        const sent = Date.parse('2026-12-01T10:00:00.000Z');
        expect(clockSkewMs('2026-12-01T10:00:00.050Z', sent, sent + 100)).toBe(0);
        expect(clockSkewMs('2026-12-01T10:00:30.050Z', sent, sent + 100)).toBe(30_000);
    });

    it('construit l’adresse WebSocket du serveur temps réel', () => {
        expect(realtimeSocketUrl({ key: 'cle', host: 'sgdc.lan', port: 443, scheme: 'https' })).toBe(
            'wss://sgdc.lan:443/app/cle?protocol=7&client=js&version=8.4.0&flash=false',
        );
        expect(realtimeSocketUrl({ key: 'k', host: '127.0.0.1', port: 8081, scheme: 'http' })).toMatch(
            /^ws:\/\/127\.0\.0\.1:8081\/app\/k\?/,
        );
    });

    it('reconnaît l’acceptation de la connexion par le serveur temps réel', () => {
        expect(isConnectionEstablished('{"event":"pusher:connection_established","data":"{}"}')).toBe(true);
        expect(isConnectionEstablished('{"event":"pusher:error"}')).toBe(false);
        expect(isConnectionEstablished('pas du JSON')).toBe(false);
    });

    it('produit un rapport lisible, sans donnée métier', () => {
        const text = formatReport(
            [
                { key: 'api', status: 'ok', detail: 'rôle : edge ; réponse médiane : 12 ms' },
                { key: 'service_worker', status: 'failed', detail: 'impossible sans HTTPS' },
                { key: 'realtime', status: 'skipped', detail: 'non configuré' },
            ],
            {
                at: new Date('2026-12-01T10:00:00Z'),
                userAgent: 'Android 13',
                url: 'https://sgdc.lan/diagnostic-reseau',
            },
        );
        expect(text.split('\n')).toEqual([
            'Diagnostic réseau SGDC — 2026-12-01T10:00:00.000Z',
            'Adresse : https://sgdc.lan/diagnostic-reseau',
            'Appareil : Android 13',
            'api : OK — rôle : edge ; réponse médiane : 12 ms',
            'service_worker : ÉCHEC — impossible sans HTTPS',
            'realtime : — — non configuré',
        ]);
    });
});
