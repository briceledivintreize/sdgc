<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, apiFetch } from '@shared/api';
import { formatMoney, translated } from '@shared/money';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { EstablishmentSettings, Money, StaffOrder, StaffOrderSummary } from '../../types';

/**
 * Commandes de la journée (Phase 4 : lecture seule ; R80 à R85).
 * Actualisation périodique en attendant le temps réel (Phase 5), annoncée comme telle.
 */
const REFRESH_SECONDS = 15;
const STATUSES = [
    'submitted',
    'accepted',
    'rejected',
    'in_preparation',
    'partially_ready',
    'ready',
    'out_for_delivery',
    'partially_delivered',
    'delivered',
    'on_hold',
    'cancelled',
    'closed',
];

const { t, d, locale } = useI18n();
const { establishment, can } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);

const orders = ref<StaffOrderSummary[]>([]);
const today = ref<string | null>(null);
const businessDate = ref<string>('');
const status = ref<string>('');
const updatedAt = ref<Date | null>(null);
const stale = ref(false);
const loadError = ref<string | null>(null);
const selected = ref<StaffOrder | null>(null);
const detail = useSubmit();
const settingsForm = useSubmit();
const settings = ref<EstablishmentSettings['orders'] | null>(null);
const settingsSaved = ref(false);
let timer: ReturnType<typeof setInterval> | undefined;

const money = (m: Money) => formatMoney(m.decimal, m.currency, locale.value);

async function refresh(): Promise<void> {
    const query = new URLSearchParams();
    if (businessDate.value) query.set('business_date', businessDate.value);
    if (status.value) query.set('status', status.value);
    try {
        const result = await apiFetch<{ data: StaffOrderSummary[]; meta: { business_date: string; today: string } }>(
            `${base.value}/orders?${query.toString()}`,
        );
        orders.value = result.data;
        today.value = result.meta.today;
        if (!businessDate.value) businessDate.value = result.meta.business_date;
        updatedAt.value = new Date();
        stale.value = false;
        loadError.value = null;
    } catch (e) {
        if (e instanceof ApiError) loadError.value = e.problem.detail ?? e.problem.title;
        else stale.value = true;
    }
}

async function open(order: StaffOrderSummary): Promise<void> {
    const result = await detail.run(() => apiFetch<{ data: StaffOrder }>(`${base.value}/orders/${order.id}`));
    selected.value = result?.data ?? null;
}

async function loadSettings(): Promise<void> {
    const result = await apiFetch<{ data: EstablishmentSettings }>(`${base.value}/settings`).catch(() => null);
    settings.value = result ? { ...result.data.orders } : null;
}

async function saveSettings(): Promise<void> {
    if (!settings.value) return;
    settingsSaved.value = false;
    const result = await settingsForm.run(() =>
        apiFetch<{ data: EstablishmentSettings }>(`${base.value}/settings`, {
            method: 'PATCH',
            body: { orders: settings.value },
        }),
    );
    if (result) {
        settings.value = { ...result.data.orders };
        settingsSaved.value = true;
    }
}

watch([businessDate, status], (_, previous) => {
    if (previous[0] !== '' || businessDate.value === '') void refresh();
});

onMounted(() => {
    void refresh();
    void loadSettings();
    timer = setInterval(() => void refresh(), REFRESH_SECONDS * 1000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div class="space-y-6">
        <section class="card space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 class="text-lg font-semibold">{{ t('pro.orders.title') }}</h2>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="block">
                        <span class="label">{{ t('pro.orders.businessDate') }}</span>
                        <input v-model="businessDate" type="date" class="input" data-testid="orders-date" />
                    </label>
                    <label class="block">
                        <span class="label">{{ t('pro.orders.status') }}</span>
                        <select v-model="status" class="input">
                            <option value="">{{ t('pro.orders.allStatuses') }}</option>
                            <option v-for="s in STATUSES" :key="s" :value="s">{{ t(`client.status.${s}`) }}</option>
                        </select>
                    </label>
                    <button
                        v-if="today && businessDate !== today"
                        type="button"
                        class="btn-secondary"
                        @click="businessDate = today"
                    >
                        {{ t('pro.orders.today') }}
                    </button>
                    <button type="button" class="btn-secondary" @click="refresh">{{ t('pro.orders.refresh') }}</button>
                </div>
            </div>

            <p class="hint" data-testid="orders-refresh-notice">
                {{ t('pro.orders.refreshing', { seconds: REFRESH_SECONDS }) }}
                <template v-if="updatedAt"> {{ t('pro.orders.lastUpdate', { time: d(updatedAt, 'time') }) }}</template>
            </p>
            <p v-if="stale && updatedAt" class="alert-error" role="status">
                {{ t('pro.orders.refreshFailed', { time: d(updatedAt, 'time') }) }}
            </p>
            <p v-if="loadError" class="alert-error" role="alert">{{ loadError }}</p>
            <p class="hint">{{ t('pro.orders.readOnly') }}</p>

            <p v-if="orders.length === 0" class="text-stone-600" data-testid="orders-empty">
                {{ t('pro.orders.empty') }}
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm" data-testid="orders-table">
                    <thead class="text-stone-500">
                        <tr>
                            <th class="py-2 pr-3">{{ t('pro.orders.number') }}</th>
                            <th class="py-2 pr-3">{{ t('pro.orders.time') }}</th>
                            <th class="py-2 pr-3">{{ t('pro.orders.table') }}</th>
                            <th class="py-2 pr-3">{{ t('pro.orders.items') }}</th>
                            <th class="py-2 pr-3">{{ t('pro.orders.total') }}</th>
                            <th class="py-2 pr-3">{{ t('pro.orders.status') }}</th>
                            <th class="py-2">{{ t('pro.orders.customer') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-200">
                        <tr
                            v-for="o in orders"
                            :key="o.id"
                            class="cursor-pointer hover:bg-stone-50"
                            data-testid="order-row"
                            @click="open(o)"
                        >
                            <td class="py-2 pr-3 text-lg font-bold">
                                <button type="button" class="underline-offset-2 hover:underline">{{ o.number }}</button>
                                <span v-if="o.is_test" class="badge ml-1 bg-red-100 text-red-800">{{
                                    t('pro.orders.test')
                                }}</span>
                            </td>
                            <td class="py-2 pr-3">{{ d(new Date(o.submitted_at), 'time') }}</td>
                            <td class="py-2 pr-3">
                                {{ o.table?.name ?? t('common.none') }}
                                <span v-if="o.table" class="text-stone-500">· {{ o.table.area }}</span>
                            </td>
                            <td class="py-2 pr-3">{{ o.items_count }}</td>
                            <td class="py-2 pr-3 whitespace-nowrap">{{ money(o.total) }}</td>
                            <td class="py-2 pr-3">
                                <span class="badge bg-teal-100 text-teal-900">{{
                                    t(`client.status.${o.status}`)
                                }}</span>
                            </td>
                            <td class="py-2">{{ o.customer_name ?? t('common.none') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="detail.message.value" class="alert-error" role="alert">{{ detail.message.value }}</p>
        </section>

        <section v-if="selected" class="card space-y-4" data-testid="order-detail">
            <div class="flex items-start justify-between gap-3">
                <h2 class="text-lg font-semibold">{{ t('pro.orders.details', { number: selected.number }) }}</h2>
                <button type="button" class="btn-secondary" @click="selected = null">
                    {{ t('pro.orders.close') }}
                </button>
            </div>
            <ul class="divide-y divide-stone-200">
                <li v-for="item in selected.items" :key="item.id" class="flex justify-between gap-3 py-2">
                    <span>
                        <strong>{{ item.quantity }} × {{ translated(item.name, locale) }}</strong>
                        <span v-if="item.options.length" class="block text-sm text-stone-600">
                            {{ item.options.map((o) => translated(o.name, locale)).join(', ') }}
                        </span>
                        <span v-if="item.note" class="block text-sm text-stone-600 italic">« {{ item.note }} »</span>
                    </span>
                    <span class="whitespace-nowrap">{{ money(item.line_total) }}</span>
                </li>
            </ul>
            <dl class="grid gap-1 text-sm">
                <div class="flex justify-between">
                    <dt>{{ t('pro.orders.subtotal') }}</dt>
                    <dd>{{ money(selected.subtotal) }}</dd>
                </div>
                <div class="flex justify-between text-stone-600">
                    <dt>{{ selected.prices_include_tax ? t('pro.orders.taxIncluded') : t('pro.orders.taxAdded') }}</dt>
                    <dd>{{ money(selected.tax_total) }}</dd>
                </div>
                <div class="flex justify-between text-base font-bold">
                    <dt>{{ t('pro.orders.total') }}</dt>
                    <dd>{{ money(selected.total) }}</dd>
                </div>
            </dl>
            <dl class="grid gap-2 sm:grid-cols-3">
                <div>
                    <dt class="label">{{ t('pro.orders.customer') }}</dt>
                    <dd>{{ selected.customer_name ?? t('common.none') }}</dd>
                </div>
                <div>
                    <dt class="label">{{ t('pro.orders.phone') }}</dt>
                    <dd>{{ selected.customer_phone ?? t('common.none') }}</dd>
                </div>
                <div>
                    <dt class="label">{{ t('pro.orders.note') }}</dt>
                    <dd>{{ selected.customer_note ?? t('common.none') }}</dd>
                </div>
            </dl>
            <div>
                <h3 class="label">{{ t('pro.orders.history') }}</h3>
                <ol class="mt-1 space-y-1 text-sm">
                    <li v-for="(h, i) in selected.history" :key="i">
                        {{ d(new Date(h.created_at), 'short') }} — {{ t(`client.status.${h.to_status}`) }}
                        <span class="text-stone-500">({{ t(`pro.orders.actors.${h.actor_type}`) }})</span>
                        <span v-if="h.reason"> : {{ h.reason }}</span>
                    </li>
                </ol>
            </div>
        </section>

        <section v-if="settings" class="card space-y-4">
            <h2 class="text-lg font-semibold">{{ t('pro.orders.settingsTitle') }}</h2>
            <p v-if="settingsSaved" class="alert-success" role="status">{{ t('pro.orders.saved') }}</p>
            <p v-if="settingsForm.message.value" class="alert-error" role="alert">{{ settingsForm.message.value }}</p>
            <fieldset class="space-y-3" :disabled="!can('establishment.update')">
                <label class="flex min-h-11 items-center gap-3">
                    <input v-model="settings.require_customer_name" type="checkbox" class="size-5" />
                    {{ t('pro.orders.requireName') }}
                </label>
                <label class="flex min-h-11 items-center gap-3">
                    <input v-model="settings.require_customer_phone" type="checkbox" class="size-5" />
                    {{ t('pro.orders.requirePhone') }}
                </label>
                <label class="flex min-h-11 items-center gap-3">
                    <input v-model="settings.allow_notes" type="checkbox" class="size-5" />
                    {{ t('pro.orders.allowNotes') }}
                </label>
                <label class="block max-w-xs">
                    <span class="label">{{ t('pro.orders.cutoff') }}</span>
                    <input v-model="settings.business_day_cutoff" type="time" class="input" />
                    <span class="hint">{{ t('pro.orders.cutoffHint') }}</span>
                    <span v-if="settingsForm.errorFor('orders.business_day_cutoff')" class="text-sm text-red-700">{{
                        settingsForm.errorFor('orders.business_day_cutoff')
                    }}</span>
                </label>
                <div v-if="can('establishment.update')" class="flex justify-end">
                    <button type="button" class="btn-primary" :disabled="settingsForm.busy.value" @click="saveSettings">
                        {{ t('common.save') }}
                    </button>
                </div>
            </fieldset>
        </section>
    </div>
</template>
