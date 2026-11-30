<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import { formatApiMoney, translated } from '@shared/money';
import { useEstablishment } from '../composables/useEstablishment';
import type { Dashboard } from '../types';

/**
 * Tableau de bord du gérant (cahier §11.1 ; R145) : données réelles de la journée
 * d'exploitation, actualisées chaque minute (annoncé à l'écran).
 */
const REFRESH_MS = 60_000;

const { t, locale } = useI18n();
const { establishment } = useEstablishment();
const board = ref<Dashboard | null>(null);
const failed = ref(false);
let timer: ReturnType<typeof setInterval> | undefined;
const money = (m: { amount: number; currency: string; decimal: string }) => formatApiMoney(m, locale.value);

async function refresh(): Promise<void> {
    try {
        board.value = (
            await apiFetch<{ data: Dashboard }>(`/establishments/${establishment.value?.id}/dashboard`)
        ).data;
        failed.value = false;
    } catch {
        failed.value = true;
    }
}

onMounted(() => {
    void refresh();
    timer = setInterval(() => void refresh(), REFRESH_MS);
});
onBeforeUnmount(() => clearInterval(timer));

const tiles = computed(() =>
    board.value
        ? [
              ['incoming', board.value.operations.incoming],
              ['preparing', board.value.operations.preparing],
              ['ready', board.value.operations.ready],
              ['delivered', board.value.operations.delivered_today],
              ['late', board.value.operations.late],
              ['tables', board.value.operations.occupied_tables],
          ]
        : [],
);
</script>

<template>
    <section class="card space-y-4" data-testid="dashboard">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-semibold">{{ t('pro.dashboard.title') }}</h2>
            <span class="hint">{{ t('pro.dashboard.refreshing') }}</span>
        </div>
        <p v-if="failed" class="alert-error" role="status">{{ t('errors.network') }}</p>

        <template v-if="board">
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                <div
                    v-for="[key, value] in tiles"
                    :key="key"
                    class="rounded-lg bg-stone-50 p-3"
                    :data-testid="`dash-${key}`"
                >
                    <p class="text-xs text-stone-600">{{ t(`pro.dashboard.${key}`) }}</p>
                    <p class="text-2xl font-bold">{{ value }}</p>
                </div>
            </div>
            <div class="grid gap-2 sm:grid-cols-3">
                <div
                    v-for="key in ['sales', 'collected', 'outstanding'] as const"
                    :key="key"
                    class="rounded-lg bg-teal-50 p-3"
                    :data-testid="`dash-${key}`"
                >
                    <p class="text-xs text-teal-900">{{ t(`pro.dashboard.${key}`) }}</p>
                    <p class="text-xl font-bold">{{ money(board[key]) }}</p>
                </div>
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
                <div>
                    <h3 class="label">{{ t('pro.dashboard.topProducts') }}</h3>
                    <p v-if="board.top_products.length === 0" class="text-sm text-stone-500">
                        {{ t('pro.dashboard.empty') }}
                    </p>
                    <ol class="text-sm">
                        <li v-for="(p, i) in board.top_products" :key="i" class="flex justify-between">
                            <span>{{ translated(p.name, locale) }} × {{ p.quantity }}</span
                            ><span>{{ money(p.amount) }}</span>
                        </li>
                    </ol>
                </div>
                <div>
                    <h3 class="label">{{ t('pro.dashboard.topCategories') }}</h3>
                    <ol class="text-sm">
                        <li v-for="(c, i) in board.top_categories" :key="i" class="flex justify-between">
                            <span>{{
                                c.name ? translated(c.name, locale) : t('pro.reports.deletedCategory')
                            }}</span><span>{{ money(c.amount) }}</span>
                        </li>
                    </ol>
                </div>
                <div>
                    <h3 class="label">{{ t('pro.dashboard.stations') }}</h3>
                    <ul class="text-sm">
                        <li v-for="s in board.stations" :key="s.station">
                            {{ s.station }} : {{ t('pro.dashboard.tickets', { n: s.tickets }, s.tickets) }}
                            <template v-if="s.average_seconds !== null">
                                · {{ t('pro.dashboard.average', { n: Math.round(s.average_seconds / 60) }) }}
                            </template>
                        </li>
                    </ul>
                </div>
                <div>
                    <h3 class="label">{{ t('pro.dashboard.waiters') }}</h3>
                    <ul class="text-sm">
                        <li v-for="w in board.waiters" :key="w.name">
                            {{ w.name }} : {{ t('pro.dashboard.deliveries', { n: w.deliveries }, w.deliveries) }}
                        </li>
                    </ul>
                </div>
            </div>
            <div data-testid="dashboard-stock">
                <h3 class="label">{{ t('pro.dashboard.stock') }}</h3>
                <p v-if="board.stock_alerts.length === 0" class="text-sm text-stone-500">
                    {{ t('pro.dashboard.stockNone') }}
                </p>
                <ul v-else class="text-sm text-red-800">
                    <li v-for="a in board.stock_alerts" :key="a.name" data-testid="dashboard-stock-alert">
                        {{
                            t('pro.dashboard.stockLine', {
                                name: a.name,
                                quantity: a.quantity,
                                unit: t(`pro.stocks.units.${a.unit}`),
                                threshold: a.threshold,
                            })
                        }}
                    </li>
                </ul>
            </div>
            <p class="text-sm text-stone-600">
                {{ board.cash_open ? t('pro.dashboard.cashOpen') : t('pro.dashboard.cashClosed') }}
            </p>
        </template>
    </section>
</template>
