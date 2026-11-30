<script setup lang="ts">
import OrderChat from '../components/OrderChat.vue';
import ServiceButtons from '../components/ServiceButtons.vue';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { ApiError, apiFetch } from '@shared/api';
import LiveBadge from '@shared/components/LiveBadge.vue';
import { formatApiMoney, translated } from '@shared/money';
import { useLiveChannel } from '@shared/realtime';
import type { CustomerOrder } from '../types';

/**
 * Suivi d'une commande par son jeton secret (cahier §4.5, §8.2 ; R83, R107).
 * Mise à jour en temps réel quand la connexion le permet ; sinon actualisation
 * périodique, annoncée comme telle. Aucun délai n'est promis (§7.6, R106).
 */
const { t, d, locale } = useI18n();
const route = useRoute();
const trackingToken = String(route.params.trackingToken);

const order = ref<CustomerOrder | null>(null);
const notFound = ref(false);
/** R150 : dernier état reçu, servi hors ligne par le service worker. */
const cachedAt = ref<Date | null>(null);

const ITEM_STYLES: Record<string, string> = {
    pending: 'bg-stone-100 text-stone-700',
    in_preparation: 'bg-amber-100 text-amber-900',
    ready: 'bg-emerald-100 text-emerald-900',
    delivered: 'bg-teal-100 text-teal-900',
    cancelled: 'bg-red-100 text-red-800 line-through',
};

async function resync(): Promise<boolean> {
    if (notFound.value) return false;
    try {
        const result = await apiFetch<{ data: CustomerOrder; meta?: { offline_cached_at?: string | null } }>(
            `/public/orders/${encodeURIComponent(trackingToken)}`,
        );
        order.value = result.data;
        cachedAt.value = result.meta?.offline_cached_at ? new Date(result.meta.offline_cached_at) : null;
        // Une réponse du cache n'est pas une donnée fraîche : l'indicateur ne passe pas « à jour ».
        return cachedAt.value === null;
    } catch (e) {
        if (e instanceof ApiError && e.status === 404) notFound.value = true;
        // Serveur injoignable : on garde le dernier état connu ; l'indicateur le signale.
        return false;
    }
}

/** Une seule fonction d'autorisation : le chat partage la connexion et le canal de suivi. */
const authorize = (channelName: string, socketId: string) =>
    apiFetch<{ auth: string }>(`/public/orders/${encodeURIComponent(trackingToken)}/realtime-auth`, {
        method: 'POST',
        body: { socket_id: socketId, channel_name: channelName },
    });

const live = useLiveChannel({
    channel: () => order.value?.realtime_channel ?? null,
    events: ['OrderStatusChanged'],
    authorize,
    resync,
});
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

            <p
                v-if="cachedAt"
                class="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900"
                role="status"
                data-testid="tracking-offline"
            >
                {{ t('live.offline') }} — {{ t('live.lastSync', { time: d(cachedAt, 'time') }) }}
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
                <p
                    v-if="order.status_reason"
                    class="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-900"
                    data-testid="status-reason"
                >
                    {{ t('client.tracking.reason', { reason: order.status_reason }) }}
                </p>
            </div>

            <div class="mt-4 rounded-2xl bg-white p-4 ring-1 ring-stone-200">
                <h2 class="font-semibold">{{ t('client.tracking.items') }}</h2>
                <ul class="mt-2 divide-y divide-stone-100">
                    <li
                        v-for="(item, i) in order.items"
                        :key="i"
                        class="flex justify-between gap-3 py-2"
                        data-testid="tracking-item"
                    >
                        <span class="min-w-0">
                            <span class="font-medium">{{ item.quantity }} × {{ translated(item.name, locale) }}</span>
                            <span v-if="item.options.length" class="block text-sm text-stone-600">
                                {{ item.options.map((o) => translated(o.name, locale)).join(', ') }}
                            </span>
                            <span v-if="item.note" class="block text-sm text-stone-500 italic"
                                >« {{ item.note }} »</span
                            >
                            <span
                                :class="[
                                    'mt-1 inline-block rounded-full px-2 text-xs font-medium',
                                    ITEM_STYLES[item.status],
                                ]"
                                data-testid="item-status"
                                >{{ t(`client.itemStatus.${item.status}`) }}</span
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

            <OrderChat
                :tracking-token="trackingToken"
                :channel="order.realtime_channel ?? null"
                :authorize="authorize"
            />

            <div class="mt-4 flex flex-col items-center gap-2 text-center" data-testid="refresh-notice">
                <LiveBadge :state="live.state.value" :last-synced-at="live.lastSyncedAt.value" />
                <p class="text-xs text-stone-500">{{ t('client.tracking.live') }}</p>
            </div>
            <button type="button" class="mx-auto mt-3 min-h-11 px-4 text-teal-800 underline" @click="live.refresh">
                {{ t('client.tracking.refresh') }}
            </button>
            <ServiceButtons />
        </template>
    </section>
</template>
