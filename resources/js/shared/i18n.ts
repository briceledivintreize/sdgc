import { createI18n } from 'vue-i18n';
import en from './locales/en';
import fr from './locales/fr';

/**
 * Interface initiale en français, architecture prête pour l'anglais
 * (en-tête du cahier, §24). Aucun texte d'interface n'est écrit en dur.
 *
 * Les textes propres à une application (ex. l'espace pro) lui sont passés en
 * paramètre : ils ne sont jamais inclus dans le bundle de l'autre application.
 */
type Locale = 'fr' | 'en';
type Messages = Record<string, unknown>;

const formats = {
    time: { hour: '2-digit', minute: '2-digit' },
    short: { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' },
} as const;

export function createAppI18n(
    extra: Partial<Record<Locale, Messages>> = {},
    locale = document.documentElement.lang || 'fr',
) {
    return createI18n({
        legacy: false,
        locale: locale.startsWith('en') ? 'en' : 'fr',
        fallbackLocale: 'fr',
        messages: {
            fr: { ...fr, ...extra.fr },
            en: { ...en, ...extra.en },
        },
        datetimeFormats: { fr: formats, en: formats },
    });
}
