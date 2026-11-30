<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import { formatApiMoney, translated } from '@shared/money';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { PeriodReport } from '../../types';

/**
 * Rapports financiers (cahier §9.5 ; R144). Chaque indicateur affiche sa définition :
 * « encaissé » et « CA brut » sont présentés côte à côte, sans compensation silencieuse.
 */
const { t, d, locale } = useI18n();
const { establishment } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);
const money = (m: { amount: number; currency: string; decimal: string }) => formatApiMoney(m, locale.value);

const from = ref('');
const to = ref('');
const today = ref('');
const report = ref<PeriodReport | null>(null);
const load = useSubmit();

async function refresh(): Promise<void> {
    const query = new URLSearchParams();
    if (from.value) query.set('from', from.value);
    if (to.value) query.set('to', to.value);
    const result = await load.run(() =>
        apiFetch<{ data: PeriodReport; meta: { today: string } }>(`${base.value}/reports/summary?${query.toString()}`),
    );
    if (!result) return;
    report.value = result.data;
    today.value = result.meta.today;
    from.value = result.data.period.from;
    to.value = result.data.period.to;
}

function showToday(): void {
    from.value = today.value;
    to.value = today.value;
    void refresh();
}

onMounted(refresh);
</script>

<template>
    <div class="space-y-6">
        <section class="card flex flex-wrap items-end gap-3">
            <h2 class="mr-auto text-lg font-semibold">{{ t('pro.reports.title') }}</h2>
            <label class="block">
                <span class="label">{{ t('pro.reports.from') }}</span>
                <input v-model="from" type="date" class="input" data-testid="report-from" />
            </label>
            <label class="block">
                <span class="label">{{ t('pro.reports.to') }}</span>
                <input v-model="to" type="date" class="input" data-testid="report-to" />
            </label>
            <button type="button" class="btn-primary" data-testid="report-refresh" @click="refresh">
                {{ t('pro.orders.refresh') }}
            </button>
            <button v-if="today" type="button" class="btn-secondary" @click="showToday">
                {{ t('pro.reports.today') }}
            </button>
        </section>
        <p v-if="load.message.value" class="alert-error" role="alert">{{ load.message.value }}</p>

        <template v-if="report">
            <p class="hint">{{ t('pro.reports.excludesTest') }} {{ t('pro.reports.definitions') }}</p>

            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-testid="report-kpis">
                <div
                    v-for="kpi in [
                        { key: 'gross', value: report.revenue.gross, hint: 'grossHint' },
                        { key: 'net', value: report.revenue.net, hint: 'netHint' },
                        { key: 'collected', value: report.collections.collected, hint: 'collectedHint' },
                        { key: 'outstanding', value: report.outstanding, hint: 'outstandingHint' },
                    ]"
                    :key="kpi.key"
                    class="card p-3"
                    :data-testid="`kpi-${kpi.key}`"
                >
                    <p class="text-sm text-stone-600">{{ t(`pro.reports.${kpi.key}`) }}</p>
                    <p class="text-2xl font-bold">{{ money(kpi.value) }}</p>
                    <p class="hint">{{ t(`pro.reports.${kpi.hint}`) }}</p>
                </div>
            </section>

            <section class="grid gap-6 lg:grid-cols-2">
                <div class="card space-y-2">
                    <h3 class="font-semibold">{{ t('pro.reports.revenue') }}</h3>
                    <dl class="grid gap-1 text-sm">
                        <div class="flex justify-between">
                            <dt>{{ t('pro.reports.gross') }}</dt>
                            <dd>{{ money(report.revenue.gross) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt>{{ t('pro.reports.taxes') }}</dt>
                            <dd>{{ money(report.revenue.taxes) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt>{{ t('pro.reports.discounts') }}</dt>
                            <dd>{{ money(report.revenue.discounts) }}</dd>
                        </div>
                        <div class="flex justify-between font-semibold">
                            <dt>{{ t('pro.reports.net') }}</dt>
                            <dd>{{ money(report.revenue.net) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt>{{ t('pro.reports.basket') }}</dt>
                            <dd data-testid="kpi-basket">{{ money(report.revenue.average_basket) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt>{{ t('pro.reports.tips') }}</dt>
                            <dd>{{ money(report.collections.tips) }}</dd>
                        </div>
                    </dl>
                </div>
                <div class="card space-y-2">
                    <h3 class="font-semibold">{{ t('pro.reports.orders') }}</h3>
                    <dl class="grid gap-1 text-sm" data-testid="report-orders">
                        <div
                            v-for="k in ['created', 'rejected', 'cancelled', 'delivered', 'closed'] as const"
                            :key="k"
                            class="flex justify-between"
                        >
                            <dt>{{ t(`pro.reports.${k}`) }}</dt>
                            <dd>{{ report.orders[k].count }} · {{ money(report.orders[k].amount) }}</dd>
                        </div>
                    </dl>
                </div>
                <div class="card space-y-2">
                    <h3 class="font-semibold">{{ t('pro.reports.byMethod') }}</h3>
                    <dl class="grid gap-1 text-sm">
                        <div
                            v-for="(row, method) in report.collections.by_method"
                            :key="method"
                            class="flex justify-between"
                        >
                            <dt>{{ t(`pro.cashier.methods.${method}`) }}</dt>
                            <dd>{{ row?.count }} · {{ row ? money(row.amount) : '' }}</dd>
                        </div>
                        <div class="flex justify-between text-stone-600">
                            <dt>{{ t('pro.reports.refunds') }}</dt>
                            <dd>
                                {{ report.collections.refunds.count }} · {{ money(report.collections.refunds.amount) }}
                            </dd>
                        </div>
                        <div class="flex justify-between text-stone-600">
                            <dt>{{ t('pro.reports.voids') }}</dt>
                            <dd>
                                {{ report.collections.voided.count }} · {{ money(report.collections.voided.amount) }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div class="card space-y-2">
                    <h3 class="font-semibold">{{ t('pro.reports.discrepancies') }}</h3>
                    <p v-if="report.cash_discrepancies.length === 0" class="text-sm text-stone-500">
                        {{ t('pro.reports.noDiscrepancy') }}
                    </p>
                    <ul class="divide-y divide-stone-200 text-sm">
                        <li v-for="s in report.cash_discrepancies" :key="s.id" class="flex justify-between py-1">
                            <span
                                >{{ d(new Date(s.closed_at), 'short')
                                }}<template v-if="s.note"> · {{ s.note }}</template></span
                            >
                            <strong :class="s.discrepancy.amount === 0 ? '' : 'text-red-800'">{{
                                money(s.discrepancy)
                            }}</strong>
                        </li>
                    </ul>
                </div>
            </section>

            <section class="grid gap-6 lg:grid-cols-2">
                <div
                    v-for="[title, rows] in [
                        ['products', report.products],
                        ['categories', report.categories],
                    ] as const"
                    :key="title"
                    class="card space-y-2"
                >
                    <h3 class="font-semibold">{{ t(`pro.reports.${title}`) }}</h3>
                    <table class="w-full text-left text-sm" :data-testid="`report-${title}`">
                        <thead class="text-stone-500">
                            <tr>
                                <th class="py-1"></th>
                                <th class="py-1 text-right">{{ t('pro.reports.quantity') }}</th>
                                <th class="py-1 text-right">{{ t('pro.reports.amount') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-200">
                            <tr v-for="(row, i) in rows" :key="i">
                                <td class="py-1">
                                    {{ row.name ? translated(row.name, locale) : t('pro.reports.deletedCategory') }}
                                </td>
                                <td class="py-1 text-right">{{ row.quantity }}</td>
                                <td class="py-1 text-right">{{ money(row.amount) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>
    </div>
</template>
