import { describe, expect, it } from 'vitest';
import { byOperationalPriority, clockOffset, columnFor, elapsedMinutes, lateLevel, newIds } from './operations';

const meta = { late_warning_minutes: 10, late_alert_minutes: 20 };

describe('écrans opérationnels (R91, R104)', () => {
    it('calcule le temps écoulé avec l’horloge du serveur', () => {
        const now = new Date('2026-11-30T20:15:30Z');
        const offset = clockOffset('2026-11-30T20:17:30Z', now);
        expect(offset).toBe(120_000);
        expect(elapsedMinutes('2026-11-30T20:00:00Z', now)).toBe(15);
        expect(elapsedMinutes('2026-11-30T20:00:00Z', now, offset)).toBe(17);
        expect(elapsedMinutes('pas une date', now)).toBe(0);
    });

    it('signale le retard au plus haut des deux sources, seulement avant « prête »', () => {
        expect(lateLevel(null, 9, meta, true)).toBeNull();
        expect(lateLevel(null, 10, meta, true)).toBe('warning');
        expect(lateLevel(null, 25, meta, true)).toBe('alert');
        expect(lateLevel('warning', 3, meta, true)).toBe('warning');
        expect(lateLevel('alert', 3, meta, false)).toBe('alert');
        expect(lateLevel(null, 60, meta, false)).toBeNull();
    });

    it('range les commandes en colonnes', () => {
        expect(columnFor('submitted')).toBe('incoming');
        expect(columnFor('on_hold')).toBe('preparing');
        expect(columnFor('partially_ready')).toBe('preparing');
        expect(columnFor('ready')).toBe('ready');
        expect(columnFor('cancelled')).toBe('done');
    });

    it('trie les urgentes d’abord, puis la plus ancienne, de façon stable', () => {
        const orders = [
            { id: 'c', priority: 'normal' as const, submitted_at: '2026-11-30T20:02:00Z' },
            { id: 'b', priority: 'urgent' as const, submitted_at: '2026-11-30T20:05:00Z' },
            { id: 'a', priority: 'normal' as const, submitted_at: '2026-11-30T20:01:00Z' },
        ];
        expect([...orders].sort(byOperationalPriority).map((o) => o.id)).toEqual(['b', 'a', 'c']);
    });

    it('repère les nouveautés depuis le dernier chargement, sans sonner au premier', () => {
        expect(newIds(null, [{ id: 'a' }])).toEqual([]);
        expect(newIds(new Set(['a']), [{ id: 'a' }, { id: 'b' }])).toEqual(['b']);
    });
});
