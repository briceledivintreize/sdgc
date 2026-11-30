<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, NetworkError, apiFetch } from '@shared/api';
import { formatApiMoney, fractionDigitsOf, minorToDecimal } from '@shared/money';
import { uuidV4 } from '@shared/uuid';
import { useEstablishment } from '../composables/useEstablishment';
import { useSubmit } from '../composables/useSubmit';
import { changeDue, decimalToMinor, splitEvenly } from '../finance';
import type { InvoiceDetail, InvoicePayment, PaymentMethod } from '../types';

/**
 * Détail d'une addition et encaissement (cahier §9.2 à §9.4 ; R131 à R138).
 * La clé d'idempotence est créée à l'ouverture du formulaire et réutilisée à chaque
 * nouvel essai : un paiement envoyé deux fois n'est compté qu'une fois (scénario 14).
 */
const props = defineProps<{ invoice: InvoiceDetail; canRecord: boolean; canCorrect: boolean }>();
const emit = defineEmits<{ updated: [invoice: InvoiceDetail]; close: [] }>();

const { t, d, locale } = useI18n();
const { establishment } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);
const money = (m: { amount: number; currency: string; decimal: string }) => formatApiMoney(m, locale.value);
const digits = computed(() => fractionDigitsOf(props.invoice.balance));

const METHODS: PaymentMethod[] = ['cash', 'card', 'mobile_money', 'other'];
const form = reactive({ amount: '', tip: '', method: 'cash' as PaymentMethod, reference: '', payer: '', received: '' });
const key = ref(uuidV4());
const sending = ref(false);
const notSent = ref(false);
const error = ref<string | null>(null);
const fieldErrors = ref<Record<string, string[]>>({});
const payers = ref(2);
const correction = reactive<{ paymentId: string | null; kind: 'void' | 'refund'; reason: string; amount: string }>({
    paymentId: null,
    kind: 'void',
    reason: '',
    amount: '',
});
const correct = useSubmit();
const manage = useSubmit();

function resetForm(): void {
    form.amount = props.invoice.balance.amount > 0 ? props.invoice.balance.decimal : '';
    form.tip = '';
    form.reference = '';
    form.payer = '';
    form.received = '';
    key.value = uuidV4();
    notSent.value = false;
}

watch(() => props.invoice.id, resetForm, { immediate: true });

const amountMinor = computed(() => decimalToMinor(form.amount, digits.value));
const change = computed(() => {
    const received = decimalToMinor(form.received, digits.value);
    if (received === null || amountMinor.value === null) return null;
    const tip = decimalToMinor(form.tip || '0', digits.value) ?? 0;
    return changeDue(received, amountMinor.value + tip);
});
const split = computed(() => splitEvenly(props.invoice.balance.amount, payers.value));
const fmt = (minor: number) =>
    formatApiMoney(
        { ...props.invoice.balance, amount: minor, decimal: minorToDecimal(minor, digits.value) },
        locale.value,
    );

async function submit(): Promise<void> {
    sending.value = true;
    error.value = null;
    fieldErrors.value = {};
    try {
        const result = await apiFetch<{ data: InvoiceDetail }>(`${base.value}/invoices/${props.invoice.id}/payments`, {
            method: 'POST',
            headers: { 'Idempotency-Key': key.value },
            body: {
                amount: form.amount,
                tip: form.tip || null,
                method: form.method,
                reference: form.reference || null,
                payer_label: form.payer || null,
            },
        });
        emit('updated', result.data);
        resetForm();
    } catch (e) {
        // Serveur injoignable : rien n'est présenté comme enregistré ; même clé au nouvel essai.
        if (e instanceof NetworkError) notSent.value = true;
        else if (e instanceof ApiError) {
            fieldErrors.value = e.problem.errors ?? {};
            error.value = e.problem.errors ? null : (e.problem.detail ?? e.problem.title);
        } else error.value = t('errors.unexpected');
    } finally {
        sending.value = false;
    }
}

function startCorrection(p: InvoicePayment, kind: 'void' | 'refund'): void {
    Object.assign(correction, { paymentId: p.id, kind, reason: '', amount: kind === 'refund' ? p.amount.decimal : '' });
}

async function confirmCorrection(): Promise<void> {
    if (!correction.paymentId) return;
    const path =
        correction.kind === 'void'
            ? `${base.value}/payments/${correction.paymentId}/void`
            : `${base.value}/payments/${correction.paymentId}/refunds`;
    const result = await correct.run(() =>
        apiFetch<{ data: InvoiceDetail }>(path, {
            method: 'POST',
            body:
                correction.kind === 'void'
                    ? { reason: correction.reason }
                    : { reason: correction.reason, amount: correction.amount },
        }),
    );
    if (result) {
        correction.paymentId = null;
        emit('updated', result.data);
    }
}

async function invoiceAction(action: 'settle' | 'void'): Promise<void> {
    const result = await manage.run(() =>
        apiFetch<{ data: InvoiceDetail }>(`${base.value}/invoices/${props.invoice.id}/${action}`, { method: 'POST' }),
    );
    if (result) emit('updated', result.data);
}

const fieldError = (name: string) => fieldErrors.value[name]?.[0];
</script>

<template>
    <section class="card space-y-4" data-testid="invoice-detail">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-lg font-semibold">
                    {{ t('pro.cashier.invoice', { number: invoice.invoice_number }) }}
                </h3>
                <p class="text-sm text-stone-600">
                    <template v-if="invoice.table">{{ invoice.table.name }} · {{ invoice.table.area }} · </template>
                    {{ t(`pro.cashier.modes.${invoice.mode}`) }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span class="badge bg-teal-100 text-teal-900" data-testid="invoice-status">{{
                    t(`pro.cashier.statuses.${invoice.status}`)
                }}</span>
                <button type="button" class="btn-secondary" @click="emit('close')">{{ t('pro.orders.close') }}</button>
            </div>
        </div>

        <ul class="divide-y divide-stone-200 text-sm">
            <li v-for="o in invoice.orders" :key="o.id" class="flex justify-between py-1">
                <span :class="{ 'line-through text-stone-500': !o.counts }">
                    {{ t('pro.cashier.orders') }} {{ o.number }} · {{ t(`client.status.${o.status}`) }}
                    <span v-if="!o.counts" class="no-underline"> ({{ t('pro.cashier.cancelledOrder') }})</span>
                </span>
                <span>{{ money(o.total) }}</span>
            </li>
        </ul>

        <dl class="grid gap-1 text-sm">
            <div class="flex justify-between">
                <dt>{{ t('pro.cashier.due') }}</dt>
                <dd data-testid="invoice-due">{{ money(invoice.due) }}</dd>
            </div>
            <div class="flex justify-between text-stone-600">
                <dt>{{ t('pro.cashier.taxIncluded') }}</dt>
                <dd>{{ money(invoice.tax_total) }}</dd>
            </div>
            <div class="flex justify-between">
                <dt>{{ t('pro.cashier.paid') }}</dt>
                <dd>{{ money(invoice.paid) }}</dd>
            </div>
            <div class="flex justify-between text-lg font-bold">
                <dt>{{ t('pro.cashier.balance') }}</dt>
                <dd data-testid="invoice-balance">{{ money(invoice.balance) }}</dd>
            </div>
        </dl>
        <p v-if="invoice.to_refund" class="alert-error">{{ t('pro.cashier.toRefund') }}</p>
        <p v-if="invoice.balance_left_reason" class="hint">
            {{ t('pro.cashier.balanceLeft', { reason: invoice.balance_left_reason }) }}
        </p>
        <p v-if="manage.message.value" class="alert-error" role="alert">{{ manage.message.value }}</p>
        <div v-if="invoice.status === 'open' && invoice.balance.amount === 0" class="flex gap-2">
            <button
                v-if="canRecord && invoice.paid.amount > 0"
                type="button"
                class="btn-secondary"
                @click="invoiceAction('settle')"
            >
                {{ t('pro.cashier.settle') }}
            </button>
            <button
                v-if="canCorrect && invoice.paid.amount === 0 && invoice.due.amount === 0"
                type="button"
                class="btn-secondary"
                @click="invoiceAction('void')"
            >
                {{ t('pro.cashier.voidInvoice') }}
            </button>
        </div>

        <!-- Encaissement (R134 à R137) -->
        <form
            v-if="canRecord && invoice.status === 'open' && invoice.balance.amount > 0"
            class="space-y-3 rounded-lg bg-stone-50 p-3"
            data-testid="payment-form"
            novalidate
            @submit.prevent="submit"
        >
            <h4 class="font-semibold">{{ t('pro.cashier.pay') }}</h4>
            <div v-if="invoice.mode === 'shared'" class="flex flex-wrap items-center gap-2 text-sm">
                <span>{{ t('pro.cashier.split') }}</span>
                <input
                    v-model.number="payers"
                    type="number"
                    min="1"
                    max="20"
                    class="input w-20"
                    data-testid="split-payers"
                />
                <span>{{ t('pro.cashier.payers') }}</span>
                <span class="hint" data-testid="split-amounts">{{
                    t('pro.cashier.splitHint', { amounts: split.map(fmt).join(' + ') })
                }}</span>
                <button
                    v-if="split.length"
                    type="button"
                    class="btn-secondary"
                    @click="form.amount = minorToDecimal(split[0]!, digits)"
                >
                    {{ fmt(split[0]!) }}
                </button>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="label">{{ t('pro.cashier.amount') }}</span>
                    <input v-model="form.amount" class="input" inputmode="decimal" data-testid="pay-amount" />
                    <span v-if="fieldError('amount')" class="text-sm text-red-700">{{ fieldError('amount') }}</span>
                </label>
                <label class="block">
                    <span class="label">{{ t('pro.cashier.method') }}</span>
                    <select v-model="form.method" class="input" data-testid="pay-method">
                        <option v-for="m in METHODS" :key="m" :value="m">{{ t(`pro.cashier.methods.${m}`) }}</option>
                    </select>
                </label>
                <label v-if="form.method !== 'cash'" class="block">
                    <span class="label">{{ t('pro.cashier.reference') }}</span>
                    <input v-model="form.reference" class="input" maxlength="80" data-testid="pay-reference" />
                    <span v-if="fieldError('reference')" class="text-sm text-red-700">{{
                        fieldError('reference')
                    }}</span>
                </label>
                <label v-else class="block">
                    <span class="label">{{ t('pro.cashier.received') }}</span>
                    <input v-model="form.received" class="input" inputmode="decimal" data-testid="pay-received" />
                    <span v-if="change !== null" class="text-sm font-semibold text-teal-900" data-testid="pay-change">{{
                        t('pro.cashier.change', { amount: fmt(change) })
                    }}</span>
                </label>
                <label class="block">
                    <span class="label">{{ t('pro.cashier.tip') }}</span>
                    <input v-model="form.tip" class="input" inputmode="decimal" data-testid="pay-tip" />
                </label>
                <label class="block">
                    <span class="label">{{ t('pro.cashier.payer') }}</span>
                    <input v-model="form.payer" class="input" maxlength="60" />
                </label>
            </div>
            <p v-if="notSent" class="alert-error" role="alert" data-testid="payment-not-sent">
                {{ t('pro.cashier.notSent') }}
            </p>
            <p v-if="error" class="alert-error" role="alert" data-testid="payment-error">{{ error }}</p>
            <p class="hint">{{ t('pro.cashier.onlineUnavailable') }}</p>
            <div class="flex justify-end">
                <button type="submit" class="btn-primary" :disabled="sending" data-testid="pay-submit">
                    {{ notSent ? t('pro.cashier.retry') : t('pro.cashier.submit') }}
                </button>
            </div>
        </form>

        <!-- Paiements : jamais supprimés (R138) -->
        <div>
            <h4 class="label">{{ t('pro.cashier.payments') }}</h4>
            <p v-if="invoice.payments.length === 0" class="text-sm text-stone-500">{{ t('pro.cashier.noPayment') }}</p>
            <ul class="divide-y divide-stone-200 text-sm">
                <li
                    v-for="p in invoice.payments"
                    :key="p.id"
                    class="space-y-1 py-2"
                    data-testid="payment-row"
                    :data-status="p.status"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span :class="{ 'line-through text-stone-500': p.status === 'voided' }">
                            <strong>{{ money(p.amount) }}</strong> · {{ t(`pro.cashier.methods.${p.method}`) }}
                            <template v-if="p.reference"> · {{ p.reference }}</template>
                            <template v-if="p.payer_label"> · {{ p.payer_label }}</template>
                            <template v-if="p.tip.amount > 0">
                                · {{ t('pro.cashier.tip') }} {{ money(p.tip) }}</template
                            >
                        </span>
                        <span class="text-stone-500">
                            {{ d(new Date(p.paid_at), 'time') }}
                            <template v-if="p.received_by">
                                · {{ t('pro.cashier.by', { name: p.received_by }) }}</template
                            >
                        </span>
                    </div>
                    <p v-if="p.status === 'voided'" class="text-xs text-red-800">
                        {{ t('pro.cashier.voided', { reason: p.void_reason ?? '' }) }}
                        <template v-if="p.voided_by"> · {{ t('pro.cashier.by', { name: p.voided_by }) }}</template>
                    </p>
                    <p v-if="p.refunded.amount > 0" class="text-xs text-amber-900">
                        {{ t('pro.cashier.refundedAmount', { amount: money(p.refunded) }) }}
                    </p>
                    <div
                        v-if="canCorrect && p.status === 'confirmed' && correction.paymentId !== p.id"
                        class="flex gap-2"
                    >
                        <button
                            v-if="invoice.status === 'open'"
                            type="button"
                            class="btn-secondary"
                            @click="startCorrection(p, 'void')"
                        >
                            {{ t('pro.cashier.void') }}
                        </button>
                        <button type="button" class="btn-secondary" @click="startCorrection(p, 'refund')">
                            {{ t('pro.cashier.refund') }}
                        </button>
                    </div>
                    <form
                        v-if="correction.paymentId === p.id"
                        class="space-y-2 rounded bg-stone-50 p-2"
                        data-testid="correction-form"
                        @submit.prevent="confirmCorrection"
                    >
                        <input
                            v-if="correction.kind === 'refund'"
                            v-model="correction.amount"
                            class="input"
                            inputmode="decimal"
                            :aria-label="t('pro.cashier.amount')"
                        />
                        <input
                            v-model="correction.reason"
                            class="input"
                            minlength="3"
                            maxlength="255"
                            required
                            :placeholder="t('pro.cashier.correctionReason')"
                            data-testid="correction-reason"
                        />
                        <p v-if="correct.message.value || correct.errorFor('reason')" class="text-sm text-red-700">
                            {{ correct.message.value ?? correct.errorFor('reason') }}
                        </p>
                        <div class="flex gap-2">
                            <button type="submit" class="btn-primary" :disabled="correct.busy.value">
                                {{ t('pro.cashier.confirm') }}
                            </button>
                            <button type="button" class="btn-secondary" @click="correction.paymentId = null">
                                {{ t('pro.cashier.cancel') }}
                            </button>
                        </div>
                    </form>
                </li>
            </ul>
        </div>
    </section>
</template>
