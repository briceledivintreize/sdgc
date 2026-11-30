<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, apiFetch } from '@shared/api';
import { formatMoney } from '@shared/money';
import OrderDetailPanel from '../../components/OrderDetailPanel.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { EstablishmentSettings, Money, StaffOrder, StaffOrderSummary } from '../../types';

/**
 * Historique des commandes par journée (R80 à R85) et règles de commande (§19,
 * R104). Le traitement en temps réel se fait sur le tableau des commandes
 * (OrderBoardPage) ; cet historique s'actualise périodiquement, ce qui est annoncé.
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
const service = ref<EstablishmentSettings['service'] | null>(null);
const billing = ref<EstablishmentSettings['billing'] | null>(null);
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
    service.value = result ? { ...result.data.service } : null;
    billing.value = result ? { ...result.data.billing } : null;
}

async function saveSettings(): Promise<void> {
    if (!settings.value) return;
    settingsSaved.value = false;
    const result = await settingsForm.run(() =>
        apiFetch<{ data: EstablishmentSettings }>(`${base.value}/settings`, {
            method: 'PATCH',
            body: {
                orders: settings.value,
                ...(service.value ? { service: service.value } : {}),
                ...(billing.value ? { billing: billing.value } : {}),
            },
        }),
    );
    if (result) {
        settings.value = { ...result.data.orders };
        service.value = { ...result.data.service };
        billing.value = { ...result.data.billing };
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
                <div>
                    <RouterLink :to="{ name: 'establishment.orders' }" class="text-sm text-teal-800 underline">{{
                        t('pro.orders.board')
                    }}</RouterLink>
                    <h2 class="text-lg font-semibold">{{ t('pro.orders.historyTitle') }}</h2>
                </div>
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

        <OrderDetailPanel v-if="selected" :order="selected" @updated="(o) => (selected = o)" @close="selected = null" />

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
                <div class="grid max-w-md gap-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="label">{{ t('pro.orders.lateWarning') }}</span>
                        <input
                            v-model.number="settings.late_warning_minutes"
                            type="number"
                            min="1"
                            max="240"
                            class="input"
                            data-testid="late-warning"
                        />
                    </label>
                    <label class="block">
                        <span class="label">{{ t('pro.orders.lateAlert') }}</span>
                        <input
                            v-model.number="settings.late_alert_minutes"
                            type="number"
                            min="2"
                            max="480"
                            class="input"
                            data-testid="late-alert"
                        />
                    </label>
                    <span class="hint sm:col-span-2">{{ t('pro.orders.lateHint') }}</span>
                </div>
                <label class="block max-w-xs">
                    <span class="label">{{ t('pro.orders.cutoff') }}</span>
                    <input v-model="settings.business_day_cutoff" type="time" class="input" />
                    <span class="hint">{{ t('pro.orders.cutoffHint') }}</span>
                    <span v-if="settingsForm.errorFor('orders.business_day_cutoff')" class="text-sm text-red-700">{{
                        settingsForm.errorFor('orders.business_day_cutoff')
                    }}</span>
                </label>
                <label v-if="billing" class="block max-w-md">
                    <span class="label">{{ t('pro.orders.billingMode') }}</span>
                    <select v-model="billing.mode" class="input" data-testid="billing-mode">
                        <option v-for="m in ['per_order', 'per_table', 'shared'] as const" :key="m" :value="m">
                            {{ t(`pro.orders.billingModes.${m}`) }}
                        </option>
                    </select>
                </label>
                <fieldset v-if="service" class="space-y-2">
                    <legend class="label">{{ t('pro.orders.serviceTitle') }}</legend>
                    <label class="flex min-h-11 items-center gap-3">
                        <input v-model="service.call_waiter_enabled" type="checkbox" class="size-5" />
                        {{ t('pro.orders.callWaiterEnabled') }}
                    </label>
                    <label class="flex min-h-11 items-center gap-3">
                        <input v-model="service.bill_request_enabled" type="checkbox" class="size-5" />
                        {{ t('pro.orders.billRequestEnabled') }}
                    </label>
                </fieldset>
                <div v-if="can('establishment.update')" class="flex justify-end">
                    <button type="button" class="btn-primary" :disabled="settingsForm.busy.value" @click="saveSettings">
                        {{ t('common.save') }}
                    </button>
                </div>
            </fieldset>
        </section>
    </div>
</template>
