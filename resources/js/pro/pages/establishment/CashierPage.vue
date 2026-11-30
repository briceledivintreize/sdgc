<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import LiveBadge from '@shared/components/LiveBadge.vue';
import { formatApiMoney } from '@shared/money';
import InvoicePanel from '../../components/InvoicePanel.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import { useStaffLive } from '../../composables/useStaffLive';
import type { BillingBoard, CashSessionReport, InvoiceDetail } from '../../types';

/**
 * Caisse (cahier §9 ; R128 à R143) : session de caisse, tables à facturer, additions
 * ouvertes et encaissement. Montants toujours recalculés par le serveur.
 */
const FINANCE_EVENTS = [
    'InvoicePrepared',
    'PaymentRecorded',
    'InvoicePaid',
    'PaymentVoided',
    'PaymentRefunded',
    'InvoiceVoided',
    'InvoiceBalanceLeft',
    'CashSessionUpdated',
    'OrderAccepted',
    'OrderStatusChanged',
    'OrderDelivered',
];

const { t, d, locale } = useI18n();
const { establishment, can } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);
const money = (m: { amount: number; currency: string; decimal: string }) => formatApiMoney(m, locale.value);

const board = ref<BillingBoard | null>(null);
const cash = ref<CashSessionReport | null>(null);
const selected = ref<InvoiceDetail | null>(null);
const openForm = reactive({ amount: '0' });
const movementForm = reactive<{ type: 'deposit' | 'expense' | 'withdrawal'; amount: string; reason: string }>({
    type: 'expense',
    amount: '',
    reason: '',
});
const closeForm = reactive({ counted: '', note: '' });
const cashAction = useSubmit();
const billing = useSubmit();

async function resync(): Promise<boolean> {
    try {
        const [b, c] = await Promise.all([
            apiFetch<BillingBoard>(`${base.value}/invoices`),
            apiFetch<{ data: CashSessionReport | null }>(`${base.value}/cash/current`),
        ]);
        board.value = b;
        cash.value = c.data;
        if (selected.value) {
            const current = [...b.data.open, ...b.data.recent].find((i) => i.id === selected.value?.id);
            if (current && current.version !== selected.value.version) await open(current.id);
        }
        return true;
    } catch {
        return false;
    }
}

const live = useStaffLive({
    channel: () => (establishment.value ? `establishment.${establishment.value.id}.floor` : null),
    resync,
    events: FINANCE_EVENTS,
});

async function open(invoiceId: string): Promise<void> {
    const result = await billing.run(() => apiFetch<{ data: InvoiceDetail }>(`${base.value}/invoices/${invoiceId}`));
    if (result) selected.value = result.data;
}

async function prepare(body: { table_session_id?: string; order_id?: string }): Promise<void> {
    const result = await billing.run(() =>
        apiFetch<{ data: InvoiceDetail }>(`${base.value}/invoices`, { method: 'POST', body }),
    );
    if (result) selected.value = result.data;
    await live.refresh();
}

function onUpdated(invoice: InvoiceDetail): void {
    selected.value = invoice;
    void live.refresh();
}

async function openCash(): Promise<void> {
    await cashAction.run(() =>
        apiFetch(`${base.value}/cash/sessions`, { method: 'POST', body: { opening_amount: openForm.amount } }),
    );
    await live.refresh();
}

async function recordMovement(): Promise<void> {
    const ok = await cashAction.run(() =>
        apiFetch(`${base.value}/cash/movements`, { method: 'POST', body: { ...movementForm } }),
    );
    if (ok !== undefined) Object.assign(movementForm, { amount: '', reason: '' });
    await live.refresh();
}

async function closeCash(): Promise<void> {
    if (!cash.value) return;
    const result = await cashAction.run(() =>
        apiFetch<{ data: CashSessionReport }>(`${base.value}/cash/sessions/${cash.value!.id}/close`, {
            method: 'POST',
            body: { counted_amount: closeForm.counted, note: closeForm.note || null },
        }),
    );
    if (result) {
        lastClosed.value = result.data;
        Object.assign(closeForm, { counted: '', note: '' });
    }
    await live.refresh();
}

const lastClosed = ref<CashSessionReport | null>(null);
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">{{ t('pro.cashier.title') }}</h2>
            <LiveBadge :state="live.state.value" :last-synced-at="live.lastSyncedAt.value" />
        </div>
        <p v-if="billing.message.value" class="alert-error" role="alert" data-testid="billing-error">
            {{ billing.message.value }}
        </p>

        <!-- Session de caisse (R139 à R142) -->
        <section class="card space-y-3" data-testid="cash-panel">
            <h3 class="font-semibold">{{ t('pro.cashier.register') }}</h3>
            <p v-if="cashAction.message.value" class="alert-error" role="alert" data-testid="cash-error">
                {{ cashAction.message.value }}
            </p>

            <div v-if="lastClosed" class="rounded-lg bg-stone-50 p-3 text-sm" data-testid="cash-closed-report">
                {{ t('pro.cashier.expected') }} :
                {{ lastClosed.expected_amount ? money(lastClosed.expected_amount) : '' }} ·
                {{ t('pro.cashier.counted') }} :
                {{ lastClosed.closing_amount ? money(lastClosed.closing_amount) : '' }} ·
                <strong data-testid="cash-discrepancy"
                    >{{ t('pro.cashier.discrepancy') }} :
                    {{ lastClosed.discrepancy ? money(lastClosed.discrepancy) : '' }}</strong
                >
            </div>

            <template v-if="!cash">
                <p class="text-stone-600" data-testid="cash-closed">{{ t('pro.cashier.closed') }}</p>
                <form v-if="can('cash.operate')" class="flex flex-wrap items-end gap-2" @submit.prevent="openCash">
                    <label class="block">
                        <span class="label">{{ t('pro.cashier.openingAmount') }}</span>
                        <input v-model="openForm.amount" class="input" inputmode="decimal" data-testid="cash-opening" />
                    </label>
                    <button type="submit" class="btn-primary" data-testid="cash-open" :disabled="cashAction.busy.value">
                        {{ t('pro.cashier.open') }}
                    </button>
                </form>
            </template>

            <template v-else>
                <p class="text-sm text-stone-600">
                    {{
                        t('pro.cashier.openedAt', {
                            time: d(new Date(cash.opened_at), 'time'),
                            name: cash.opened_by ?? '',
                        })
                    }}
                </p>
                <p class="text-xl font-bold">
                    {{ t('pro.cashier.expected') }} :
                    <span data-testid="cash-expected">{{ money(cash.current_expected) }}</span>
                </p>
                <ul class="flex flex-wrap gap-2 text-sm">
                    <li
                        v-for="(row, method) in cash.payments_by_method"
                        :key="method"
                        class="badge bg-stone-100 text-stone-800"
                    >
                        {{ t(`pro.cashier.methods.${method}`) }} : {{ row?.count }} · {{ row ? money(row.amount) : '' }}
                    </li>
                    <li v-if="cash.tips.amount > 0" class="badge bg-stone-100 text-stone-800">
                        {{ t('pro.cashier.tip') }} : {{ money(cash.tips) }}
                    </li>
                </ul>

                <form
                    v-if="can('cash.operate')"
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="recordMovement"
                >
                    <label class="block">
                        <span class="label">{{ t('pro.cashier.movement') }}</span>
                        <select v-model="movementForm.type" class="input">
                            <option
                                v-for="type in ['deposit', 'expense', 'withdrawal'] as const"
                                :key="type"
                                :value="type"
                            >
                                {{ t(`pro.cashier.movementTypes.${type}`) }}
                            </option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="label">{{ t('pro.cashier.amount') }}</span>
                        <input v-model="movementForm.amount" class="input w-32" inputmode="decimal" />
                    </label>
                    <label class="block flex-1">
                        <span class="label">{{ t('pro.cashier.reason') }}</span>
                        <input v-model="movementForm.reason" class="input" maxlength="255" />
                    </label>
                    <button type="submit" class="btn-secondary" :disabled="cashAction.busy.value">
                        {{ t('pro.cashier.add') }}
                    </button>
                </form>

                <form
                    v-if="can('cash.operate')"
                    class="space-y-2 rounded-lg bg-stone-50 p-3"
                    @submit.prevent="closeCash"
                >
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="block">
                            <span class="label">{{ t('pro.cashier.counted') }}</span>
                            <input
                                v-model="closeForm.counted"
                                class="input w-40"
                                inputmode="decimal"
                                data-testid="cash-counted"
                            />
                        </label>
                        <label class="block flex-1">
                            <span class="label">{{ t('pro.cashier.closeNote') }}</span>
                            <input v-model="closeForm.note" class="input" maxlength="255" data-testid="cash-note" />
                        </label>
                        <button
                            type="submit"
                            class="btn-danger"
                            data-testid="cash-close"
                            :disabled="cashAction.busy.value"
                        >
                            {{ t('pro.cashier.close') }}
                        </button>
                    </div>
                    <p class="hint">{{ t('pro.cashier.closeNoteHint') }}</p>
                </form>

                <details>
                    <summary class="cursor-pointer text-sm font-medium">
                        {{ t('pro.cashier.journal') }} ({{ cash.movements.length }})
                    </summary>
                    <ul class="mt-2 divide-y divide-stone-200 text-sm" data-testid="cash-journal">
                        <li v-for="m in cash.movements" :key="m.id" class="flex justify-between gap-2 py-1">
                            <span>
                                {{ d(new Date(m.created_at), 'time') }} · {{ t(`pro.cashier.movementTypes.${m.type}`) }}
                                <template v-if="m.reason"> · {{ m.reason }}</template>
                            </span>
                            <span :class="m.direction === 'in' ? 'text-emerald-800' : 'text-red-800'">
                                {{ m.direction === 'in' ? '+' : '−' }} {{ money(m.amount) }}
                            </span>
                        </li>
                    </ul>
                </details>
            </template>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="space-y-6">
                <!-- Tables à facturer (R129, R130) -->
                <section class="space-y-2" data-testid="to-bill">
                    <h3 class="font-semibold">{{ t('pro.cashier.toBill') }}</h3>
                    <p v-if="board && board.data.to_bill.length === 0" class="text-sm text-stone-500">
                        {{ t('pro.cashier.nothingToBill') }}
                    </p>
                    <article
                        v-for="row in board?.data.to_bill ?? []"
                        :key="row.table_session_id"
                        class="card space-y-2 p-3"
                        data-testid="to-bill-row"
                    >
                        <div class="flex items-center justify-between">
                            <strong class="text-lg"
                                >{{ row.table?.name }}
                                <span class="text-sm font-normal text-stone-500">{{ row.table?.area }}</span></strong
                            >
                            <span class="font-semibold">{{ money(row.total) }}</span>
                        </div>
                        <p class="text-sm text-stone-600">{{ row.orders.map((o) => o.number).join(', ') }}</p>
                        <template v-if="board?.meta.can_record">
                            <button
                                v-if="board.meta.billing_mode !== 'per_order'"
                                type="button"
                                class="btn-primary"
                                data-testid="prepare-invoice"
                                @click="prepare({ table_session_id: row.table_session_id })"
                            >
                                {{ t('pro.cashier.prepare') }}
                            </button>
                            <div v-else class="flex flex-wrap gap-2">
                                <button
                                    v-for="o in row.orders"
                                    :key="o.id"
                                    type="button"
                                    class="btn-secondary"
                                    data-testid="prepare-invoice"
                                    @click="prepare({ order_id: o.id })"
                                >
                                    {{ t('pro.cashier.prepare') }} {{ o.number }}
                                </button>
                            </div>
                        </template>
                    </article>
                </section>

                <!-- Additions ouvertes et récentes -->
                <section class="space-y-2" data-testid="open-invoices">
                    <h3 class="font-semibold">{{ t('pro.cashier.openInvoices') }}</h3>
                    <p v-if="board && board.data.open.length === 0" class="text-sm text-stone-500">
                        {{ t('pro.cashier.noOpenInvoice') }}
                    </p>
                    <button
                        v-for="inv in board?.data.open ?? []"
                        :key="inv.id"
                        type="button"
                        class="card flex w-full items-center justify-between p-3 text-left"
                        data-testid="open-invoice"
                        @click="open(inv.id)"
                    >
                        <span>
                            <strong>{{ inv.table?.name ?? inv.invoice_number }}</strong>
                            <span class="block text-xs text-stone-500"
                                >{{ inv.invoice_number }} · {{ inv.order_numbers.join(', ') }}</span
                            >
                        </span>
                        <span class="text-right">
                            <span class="block font-semibold">{{ money(inv.balance) }}</span>
                            <span v-if="inv.to_refund" class="badge bg-red-100 text-red-800">{{
                                t('pro.cashier.toRefund')
                            }}</span>
                        </span>
                    </button>
                </section>

                <section v-if="board?.data.recent.length" class="space-y-2">
                    <h3 class="font-semibold">{{ t('pro.cashier.recentInvoices') }}</h3>
                    <button
                        v-for="inv in board.data.recent"
                        :key="inv.id"
                        type="button"
                        class="flex w-full justify-between rounded px-2 py-1 text-left text-sm hover:bg-stone-50"
                        data-testid="recent-invoice"
                        @click="open(inv.id)"
                    >
                        <span
                            >{{ inv.invoice_number }} · {{ inv.table?.name }} ·
                            {{ t(`pro.cashier.statuses.${inv.status}`) }}</span
                        >
                        <span>{{ money(inv.paid) }}</span>
                    </button>
                </section>
            </div>

            <InvoicePanel
                v-if="selected"
                :invoice="selected"
                :can-record="board?.meta.can_record ?? false"
                :can-correct="board?.meta.can_correct ?? false"
                @updated="onUpdated"
                @close="selected = null"
            />
        </div>
    </div>
</template>
