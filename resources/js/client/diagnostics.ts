import type { RealtimeConfig } from '@shared/realtime';

/**
 * Diagnostic réseau du prototype Edge (docs/16 R194) : fonctions pures, sans donnée
 * métier. La page les assemble ; le rapport est copié par le testeur, jamais envoyé.
 */

export type CheckStatus = 'ok' | 'failed' | 'skipped';

export interface CheckResult {
    key: 'origin' | 'api' | 'clock' | 'service_worker' | 'realtime' | 'storage' | 'network';
    status: CheckStatus;
    detail: string;
}

export function median(values: number[]): number | null {
    if (values.length === 0) return null;
    const sorted = [...values].sort((a, b) => a - b);
    const mid = Math.floor(sorted.length / 2);
    return sorted.length % 2 === 1 ? sorted[mid]! : Math.round((sorted[mid - 1]! + sorted[mid]!) / 2);
}

/**
 * Écart d'horloge appareil → serveur, en millisecondes : l'heure du serveur est comparée
 * au milieu de l'aller-retour (positif : le serveur est en avance).
 */
export function clockSkewMs(serverIso: string, sentAt: number, receivedAt: number): number {
    return Date.parse(serverIso) - Math.round((sentAt + receivedAt) / 2);
}

/** Adresse WebSocket du serveur temps réel (protocole Pusher parlé par Reverb). */
export function realtimeSocketUrl(config: RealtimeConfig): string {
    const scheme = config.scheme === 'https' ? 'wss' : 'ws';
    return `${scheme}://${config.host}:${config.port}/app/${encodeURIComponent(config.key)}?protocol=7&client=js&version=8.4.0&flash=false`;
}

/** Le serveur temps réel a-t-il accepté la connexion ? */
export function isConnectionEstablished(message: string): boolean {
    try {
        return (JSON.parse(message) as { event?: string }).event === 'pusher:connection_established';
    } catch {
        return false;
    }
}

/** Rapport texte à coller dans la feuille de résultats (docs/16 §5). */
export function formatReport(results: CheckResult[], context: { at: Date; userAgent: string; url: string }): string {
    const mark: Record<CheckStatus, string> = { ok: 'OK', failed: 'ÉCHEC', skipped: '—' };
    return [
        `Diagnostic réseau SGDC — ${context.at.toISOString()}`,
        `Adresse : ${context.url}`,
        `Appareil : ${context.userAgent}`,
        ...results.map((r) => `${r.key} : ${mark[r.status]} — ${r.detail}`),
    ].join('\n');
}
