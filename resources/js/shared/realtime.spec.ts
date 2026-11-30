import { describe, expect, it } from 'vitest';
import {
    FALLBACK_REFRESH_MS,
    LIVE_SAFETY_REFRESH_MS,
    liveStateFor,
    readRealtimeConfig,
    refreshDelayFor,
} from './realtime';

function docWith(content: string | null): Document {
    const doc = document.implementation.createHTMLDocument('test');
    if (content !== null) {
        const meta = doc.createElement('meta');
        meta.setAttribute('name', 'sgdc-realtime');
        meta.setAttribute('content', content);
        doc.head.appendChild(meta);
    }
    return doc;
}

describe('temps réel (R99, R102)', () => {
    it('lit la configuration publique posée par le serveur', () => {
        expect(readRealtimeConfig(docWith('{"key":"k","host":"ws.exemple.test","port":443,"scheme":"https"}'))).toEqual(
            {
                key: 'k',
                host: 'ws.exemple.test',
                port: 443,
                scheme: 'https',
            },
        );
    });

    it('se replie sur l’actualisation périodique sans configuration valide', () => {
        expect(readRealtimeConfig(docWith(null))).toBeNull();
        expect(readRealtimeConfig(docWith('pas du json'))).toBeNull();
        expect(readRealtimeConfig(docWith('{"key":"k"}'))).toBeNull();
    });

    it('traduit l’état de la connexion en indicateur honnête', () => {
        expect(liveStateFor('connected', true)).toBe('live');
        expect(liveStateFor('connecting', true)).toBe('reconnecting');
        expect(liveStateFor('unavailable', true)).toBe('reconnecting');
        expect(liveStateFor('unavailable', false)).toBe('offline');
        expect(liveStateFor('connected', false)).toBe('offline');
        expect(liveStateFor('disconnected', true)).toBe('offline');
        expect(liveStateFor('failed', true)).toBe('polling');
    });

    it('resynchronise souvent hors ligne, et par sécurité en direct', () => {
        expect(refreshDelayFor('live')).toBe(LIVE_SAFETY_REFRESH_MS);
        expect(refreshDelayFor('polling')).toBe(FALLBACK_REFRESH_MS);
        expect(refreshDelayFor('reconnecting')).toBe(FALLBACK_REFRESH_MS);
    });
});
