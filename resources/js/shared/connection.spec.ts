import { describe, expect, it } from 'vitest';
import { NetworkError } from './api';
import { createConnectionMonitor, type ConnectionProbe, type SystemStatus } from './connection';

const okStatus: SystemStatus = {
    status: 'ok',
    api_version: 'v1',
    node_role: 'cloud',
    server_time: '2026-11-29T12:00:00.000Z',
};
const fixedNow = new Date('2026-11-29T12:00:00Z');

function probe(overrides: Partial<ConnectionProbe>): ConnectionProbe {
    return {
        isBrowserOnline: () => true,
        fetchStatus: async () => okStatus,
        now: () => fixedNow,
        ...overrides,
    };
}

describe('createConnectionMonitor', () => {
    it('est « online » quand le serveur répond, et mémorise le dernier contact', async () => {
        const monitor = createConnectionMonitor(probe({}));

        expect(await monitor.check()).toBe('online');
        expect(monitor.nodeRole.value).toBe('cloud');
        expect(monitor.lastContactAt.value).toEqual(fixedNow);
    });

    it('est « degraded » quand l’appareil a du réseau mais que le serveur ne répond pas', async () => {
        const monitor = createConnectionMonitor(
            probe({
                fetchStatus: async () => {
                    throw new NetworkError();
                },
            }),
        );

        expect(await monitor.check()).toBe('degraded');
        expect(monitor.lastContactAt.value).toBeNull();
    });

    it('est « offline » sans réseau, sans même interroger le serveur', async () => {
        let called = false;
        const monitor = createConnectionMonitor(
            probe({
                isBrowserOnline: () => false,
                fetchStatus: async () => {
                    called = true;
                    return okStatus;
                },
            }),
        );

        expect(await monitor.check()).toBe('offline');
        expect(called).toBe(false);
    });

    it('conserve l’heure du dernier contact réussi après une perte de connexion', async () => {
        let online = true;
        const monitor = createConnectionMonitor(probe({ isBrowserOnline: () => online }));

        await monitor.check();
        online = false;
        await monitor.check();

        expect(monitor.state.value).toBe('offline');
        expect(monitor.lastContactAt.value).toEqual(fixedNow);
    });
});
