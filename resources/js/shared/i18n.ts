import { createI18n } from 'vue-i18n';
import en from './locales/en';
import fr from './locales/fr';

/**
 * Interface initiale en français, architecture prête pour l'anglais
 * (en-tête du cahier, §24). Aucun texte d'interface n'est écrit en dur.
 */
export type MessageSchema = typeof fr;

const datetimeFormats = {
    fr: { time: { hour: '2-digit', minute: '2-digit' } },
    en: { time: { hour: '2-digit', minute: '2-digit' } },
} as const;

export function createAppI18n(locale = document.documentElement.lang || 'fr') {
    return createI18n<[MessageSchema], 'fr' | 'en'>({
        legacy: false,
        locale: locale.startsWith('en') ? 'en' : 'fr',
        fallbackLocale: 'fr',
        messages: { fr, en },
        datetimeFormats,
    });
}
