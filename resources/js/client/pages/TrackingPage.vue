<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { ApiError, apiFetch } from '@shared/api';
import { formatApiMoney, translated } from '@shared/money';
import type { CustomerOrder } from '../types';

/**
 * Suivi d'une commande par son jeton secret (cahier §4.5, §8.2 ; R83, R84).
 * Pas encore de temps réel (Phase 5) : actualisation périodique, annoncée comme
 * telle. Aucun délai n'est promis (§7.6).
 */
const REFRESH_SECONDS = 15;

const { t, d, locale } = useI18n();
const route = useRoute();
const trackingToken = String(route.params.trackingToken);

const order = ref<CustomerOrder | null>(null);
const notFound = ref(false);
const stale = ref(false);
const updatedAt = ref<Date | null>(null);
let timer: ReturnType<typeof setInterval> | undefined;

async function refresh(): Promise<void> {
    try {
        order.value = (
            await apiFetch<{ data: CustomerOrder }>(`/public/orders/${encodeURIComponent(trackingToken)}`)
        ).data;
        updatedAt.value = new Date();
        stale.value = false;
    } catch (e) {
        if (e instanceof ApiError && e.status === 404) {
            notFound.value = true;
            clearInterval(timer);
        } else {
            // Serveur injoignable : on garde le dernier état connu et on le signale.
            stale.value = true;
        }
    }
}

onMounted(() => {
    void refresh();
    timer = setInterval(() => void refresh(), REFRESH_SECONDS * 1000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <section class="flex flex-1 flex-col py-2">
        <div
            v-if="notFound"
            class="my-auto rounded-2xl bg-white p-6 shadow-sm ring-1 ring-stone-200"
            role="alert"
            data-testid="tracking-not-found"
        >
            {{ t('client.tracking.notFound') }}
        </div>

        <p v-else-if="!order" class="my-auto text-center text-stone-600" role="status">{{ t('common.loading') }}</p>

        <template v-else>
            <p
                v-if="order.is_test"
                class="rounded-xl bg-red-600 p-3 text-center text-sm font-bold text-white"
                data-testid="test-banner"
            >
                {{ t('client.tracking.testOrder') }}
            </p>

            <div class="mt-3 rounded-2xl bg-white p-6 text-center shadow-sm ring-1 ring-stone-200">
                <p class="text-sm text-stone-500">
                    {{ t('client.tracking.title') }}<template v-if="order.table"> · {{ order.table }}</template>
                </p>
                <p class="mt-2 text-5xl font-bold tracking-wider" data-testid="order-number">{{ order.number }}</p>
                <p
                    class="mt-3 inline-block rounded-full bg-teal-100 px-4 py-1 text-lg font-semibold text-teal-900"
                    data-testid="order-status"
                >
                    {{ t(`client.status.${order.status}`) }}
                </p>
                <p v-if="order.status === 'submitted'" class="mt-3 text-sm text-stone-600">
                    {{ t('client.tracking.receivedHint') }}
                </p>
            </div>

            <div class="mt-4 rounded-2xl bg-white p-4 ring-1 ring-stone-200">
                <h2 class="font-semibold">{{ t('client.tracking.items') }}</h2>
                <ul class="mt-2 divide-y divide-stone-100">
                    <li v-for="(item, i) in order.items" :key="i" class="flex justify-between gap-3 py-2">
                        <span class="min-w-0">
                            <span class="font-medium">{{ item.quantity }} × {{ translated(item.name, locale) }}</span>
                            <span v-if="item.options.length" class="block text-sm text-stone-600">
                                {{ item.options.map((o) => translated(o.name, locale)).join(', ') }}
                            </span>
                            <span v-if="item.note" class="block text-sm text-stone-500 italic"
                                >« {{ item.note }} »</span
                            >
                        </span>
                        <span class="whitespace-nowrap">{{ formatApiMoney(item.line_total, locale) }}</span>
                    </li>
                </ul>
                <div class="mt-2 flex justify-between border-t border-stone-200 pt-2 text-lg font-bold">
                    <span>{{ t('client.tracking.total') }}</span>
                    <span data-testid="order-total">{{ formatApiMoney(order.total, locale) }}</span>
                </div>
            </div>

            <p class="mt-4 text-center text-xs text-stone-500" data-testid="refresh-notice">
                {{ t('client.tracking.refreshing', { seconds: REFRESH_SECONDS }) }}
                <template v-if="updatedAt">
                    {{ t('client.tracking.lastUpdate', { time: d(updatedAt, 'time') }) }}
                </template>
            </p>
            <p
                v-if="stale && updatedAt"
                class="mt-2 rounded-xl bg-amber-50 p-3 text-center text-sm text-amber-900"
                role="status"
            >
                {{ t('client.tracking.refreshFailed', { time: d(updatedAt, 'time') }) }}
            </p>
            <button type="button" class="mx-auto mt-3 min-h-11 px-4 text-teal-800 underline" @click="refresh">
                {{ t('client.tracking.refresh') }}
            </button>
        </template>
    </section>
</template>
