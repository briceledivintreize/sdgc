<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { ApiError, apiFetch, NetworkError } from '@shared/api';

/**
 * Arrivée du client après un scan (cahier §4.1, §4.2).
 * Vérification visuelle : établissement, zone et table affichés avant toute commande.
 * Le navigateur n'envoie jamais de numéro de table : tout vient du jeton (R43).
 */
interface QrArrival {
    mode: 'production' | 'test';
    establishment: { name: string; slug: string; locale: string; currency: string };
    area: { name: string };
    table: { name: string; label: string };
    ordering: { available: boolean; reason: string | null };
}

const { t } = useI18n();
const route = useRoute();
const token = String(route.params.token);

const loading = ref(true);
const arrival = ref<QrArrival | null>(null);
const error = ref<'invalid' | 'unavailable' | 'network' | null>(null);

async function arrive(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        // Ouvre (ou reprend) la session client de ce navigateur, dans un cookie httpOnly.
        arrival.value = (
            await apiFetch<{ data: QrArrival }>(`/public/qr/${encodeURIComponent(token)}/session`, { method: 'POST' })
        ).data;
        document.title = arrival.value.establishment.name;
    } catch (e) {
        if (e instanceof NetworkError) error.value = 'network';
        else if (e instanceof ApiError && ['table_unavailable', 'establishment_unavailable'].includes(e.code))
            error.value = 'unavailable';
        else error.value = 'invalid';
    } finally {
        loading.value = false;
    }
}

onMounted(arrive);
</script>

<template>
    <section class="my-auto space-y-4">
        <p v-if="loading" class="text-center text-stone-600" role="status">{{ t('client.qr.loading') }}</p>

        <div
            v-else-if="error"
            class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-stone-200"
            role="alert"
            data-testid="qr-error"
        >
            <p class="text-stone-800">{{ t(`client.qr.${error}`) }}</p>
            <button
                v-if="error === 'network'"
                type="button"
                class="mt-4 min-h-11 rounded-lg bg-teal-700 px-4 font-semibold text-white"
                @click="arrive"
            >
                {{ t('client.qr.retry') }}
            </button>
        </div>

        <template v-else-if="arrival">
            <p
                v-if="arrival.mode === 'test'"
                class="rounded-xl bg-red-600 p-3 text-center text-sm font-bold text-white"
                data-testid="test-banner"
            >
                {{ t('client.qr.testMode') }}
            </p>

            <div class="rounded-2xl bg-white p-6 text-center shadow-sm ring-1 ring-stone-200">
                <p class="text-sm tracking-wide text-stone-500 uppercase">{{ arrival.establishment.name }}</p>
                <p class="mt-4 text-stone-600">{{ t('client.qr.youAreAt') }}</p>
                <h1 class="text-4xl font-bold" data-testid="table-name">
                    {{ arrival.table.label }} {{ arrival.table.name }}
                </h1>
                <p class="mt-1 text-stone-600" data-testid="area-name">{{ arrival.area.name }}</p>
                <p class="mt-4 text-xs text-stone-500">{{ t('client.qr.checkTable') }}</p>
            </div>

            <!-- Honnêteté (§0.1 r.8) : on n'annonce la commande que si elle est réellement ouverte. -->
            <p
                v-if="!arrival.ordering.available"
                class="rounded-xl bg-amber-50 p-4 text-amber-900 ring-1 ring-amber-200"
                data-testid="ordering-unavailable"
            >
                {{ t('client.qr.ordersPaused') }}
            </p>

            <!-- Le menu reste consultable même quand la commande est suspendue (R69). -->
            <RouterLink
                :to="{ name: 'menu', params: { token } }"
                class="flex min-h-14 items-center justify-center rounded-2xl bg-teal-700 px-4 text-lg font-semibold text-white"
                data-testid="see-menu"
            >
                {{ t('client.menu.seeMenu') }}
            </RouterLink>
        </template>
    </section>
</template>
