import type { LateLevel, OperationsMeta, StaffOrderSummary } from './types';

/**
 * Règles d'affichage des écrans opérationnels (cahier §7.3, §7.6 ; R91, R104).
 * Le serveur fait autorité : il signale les retards (R105) et fixe l'ordre. Ces
 * fonctions ne servent qu'à l'affichage entre deux rechargements (temps écoulé).
 */

/** Écart entre l'horloge du serveur et celle de l'appareil, en millisecondes. */
export function clockOffset(serverTime: string, deviceNow: Date = new Date()): number {
    const server = Date.parse(serverTime);
    return Number.isNaN(server) ? 0 : server - deviceNow.getTime();
}

/** Minutes écoulées depuis la réception, selon l'horloge du serveur. */
export function elapsedMinutes(submittedAt: string, now: Date, offsetMs = 0): number {
    const start = Date.parse(submittedAt);
    if (Number.isNaN(start)) return 0;
    return Math.max(0, Math.floor((now.getTime() + offsetMs - start) / 60_000));
}

/** Niveau de retard affiché : le plus élevé entre le signalement serveur et le temps écoulé. */
export function lateLevel(
    serverLevel: LateLevel,
    minutes: number,
    meta: Pick<OperationsMeta, 'late_warning_minutes' | 'late_alert_minutes'>,
    notReadyYet: boolean,
): LateLevel {
    if (serverLevel === 'alert' || (notReadyYet && minutes >= meta.late_alert_minutes)) return 'alert';
    if (serverLevel === 'warning' || (notReadyYet && minutes >= meta.late_warning_minutes)) return 'warning';
    return null;
}

/** Statuts encore soumis aux seuils de retard (R104). */
export const LATE_CANDIDATE_STATUSES = ['submitted', 'accepted', 'on_hold', 'in_preparation', 'partially_ready'];

export type BoardColumn = 'incoming' | 'preparing' | 'ready' | 'done';

/** Colonnes du tableau des commandes (§7.3, §16.3). */
export function columnFor(status: string): BoardColumn {
    if (status === 'submitted') return 'incoming';
    if (['accepted', 'on_hold', 'in_preparation', 'partially_ready'].includes(status)) return 'preparing';
    if (['ready', 'out_for_delivery', 'partially_delivered'].includes(status)) return 'ready';
    return 'done';
}

/** R91 : urgentes d'abord, puis la plus ancienne — ordre stable, jamais modifié en silence. */
export function byOperationalPriority<T extends Pick<StaffOrderSummary, 'priority' | 'submitted_at' | 'id'>>(
    a: T,
    b: T,
): number {
    if (a.priority !== b.priority) return a.priority === 'urgent' ? -1 : 1;
    if (a.submitted_at !== b.submitted_at) return a.submitted_at < b.submitted_at ? -1 : 1;
    return a.id < b.id ? -1 : a.id > b.id ? 1 : 0;
}

/** Nouveaux identifiants apparus depuis le dernier chargement (déclenche le son, R103). */
export function newIds(previous: ReadonlySet<string> | null, current: readonly { id: string }[]): string[] {
    if (previous === null) return [];
    return current.map((x) => x.id).filter((id) => !previous.has(id));
}
