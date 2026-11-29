import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, NetworkError } from '@shared/api';

/**
 * Exécute une action serveur en exposant l'état d'envoi, les erreurs par champ
 * (validation 422) et un message général. Un serveur injoignable est annoncé
 * comme tel : rien n'a été enregistré (cahier §0.1 r.8).
 */
export function useSubmit() {
    const { t } = useI18n();
    const busy = ref(false);
    const fieldErrors = ref<Record<string, string[]>>({});
    const message = ref<string | null>(null);

    async function run<T>(action: () => Promise<T>): Promise<T | undefined> {
        busy.value = true;
        fieldErrors.value = {};
        message.value = null;

        try {
            return await action();
        } catch (error) {
            if (error instanceof ApiError) {
                fieldErrors.value = error.problem.errors ?? {};
                message.value = error.problem.errors ? null : (error.problem.detail ?? error.problem.title);
            } else if (error instanceof NetworkError) {
                message.value = t('errors.network');
            } else {
                message.value = t('errors.unexpected');
                console.error(error);
            }
            return undefined;
        } finally {
            busy.value = false;
        }
    }

    function errorFor(field: string): string | undefined {
        return fieldErrors.value[field]?.[0];
    }

    return { busy, fieldErrors, message, run, errorFor };
}

/** Clé i18n d'une permission ou d'une action d'audit (« team.invite » → « team_invite »). */
export function i18nKey(key: string): string {
    return key.replace(/\./g, '_');
}
