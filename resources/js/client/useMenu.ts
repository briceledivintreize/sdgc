import { ref } from 'vue';
import { ApiError, apiFetch, NetworkError } from '@shared/api';
import type { Menu } from './types';

export type MenuError = 'session' | 'network' | 'unexpected';

/**
 * Menu de la table du client (GET /public/menu), partagé entre le menu et le panier.
 * L'établissement et la table viennent de la session client (cookie), jamais de l'URL.
 */
const menu = ref<Menu | null>(null);
const loading = ref(false);
const error = ref<MenuError | null>(null);
/** R149 : heure du menu servi hors ligne par le service worker ; null s'il vient du serveur. */
const cachedAt = ref<Date | null>(null);

export function useMenu() {
    async function load(): Promise<void> {
        loading.value = true;
        error.value = null;
        try {
            const result = await apiFetch<{ data: Menu; meta?: { offline_cached_at?: string | null } }>('/public/menu');
            menu.value = result.data;
            cachedAt.value = result.meta?.offline_cached_at ? new Date(result.meta.offline_cached_at) : null;
            document.title = menu.value.establishment.name;
        } catch (e) {
            if (e instanceof ApiError && e.code === 'customer_session_required') error.value = 'session';
            else if (e instanceof NetworkError) error.value = 'network';
            else error.value = 'unexpected';
        } finally {
            loading.value = false;
        }
    }

    return { menu, loading, error, cachedAt, load };
}
