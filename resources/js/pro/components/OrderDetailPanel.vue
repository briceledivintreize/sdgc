<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import { formatMoney, translated } from '@shared/money';
import { useEstablishment } from '../composables/useEstablishment';
import { useSubmit } from '../composables/useSubmit';
import type { Money, StaffOrder } from '../types';

/**
 * Détail d'une commande et décisions du personnel (cahier §7.2, §7.3 ; R86 à R90).
 * Les boutons suivent les permissions et le statut, mais c'est le serveur qui
 * tranche : une décision devenue impossible est refusée (409) et l'écran se met à jour.
 */
const props = defineProps<{ order: StaffOrder }>();
const emit = defineEmits<{ updated: [order: StaffOrder]; close: [] }>();

type ReasonAction = 'reject' | 'hold' | 'cancel' | 'urgent' | 'normal';

const { t, d, locale } = useI18n();
const { establishment, can } = useEstablishment();
const action = useSubmit();
const pending = ref<ReasonAction | null>(null);
const reason = ref('');

// Décision D7 (docs/15 R197) : effacement sur demande des données du client.
const erase = useSubmit();
const erasing = ref(false);
const eraseReason = ref('');
const eraseSamePhone = ref(false);
const erased = ref<Record<string, number> | null>(null);

watch(
    () => props.order.id,
    () => {
        pending.value = null;
        reason.value = '';
        erasing.value = false;
        eraseReason.value = '';
        eraseSamePhone.value = false;
        erased.value = null;
    },
);

async function confirmErase(): Promise<void> {
    const base = `/establishments/${establishment.value?.id}/orders/${props.order.id}`;
    const result = await erase.run(() =>
        apiFetch<{ data: Record<string, number> }>(`${base}/erase-customer-data`, {
            method: 'POST',
            body: { reason: eraseReason.value.trim(), same_phone: eraseSamePhone.value },
        }),
    );
    if (!result) return;
    erased.value = result.data;
    erasing.value = false;
    eraseReason.value = '';
    eraseSamePhone.value = false;
    const fresh = await apiFetch<{ data: StaffOrder }>(base).catch(() => null);
    if (fresh) emit('updated', fresh.data);
}

const money = (m: Money) => formatMoney(m.decimal, m.currency, locale.value);
const status = computed(() => props.order.status);
const finished = computed(() => ['delivered', 'closed', 'rejected', 'cancelled'].includes(status.value));

const canAccept = computed(() => status.value === 'submitted' && can('orders.accept'));
const canHold = computed(() => ['accepted', 'in_preparation'].includes(status.value) && can('orders.hold'));
const canResume = computed(() => status.value === 'on_hold' && can('orders.hold'));
const canCancel = computed(
    () =>
        ['accepted', 'on_hold', 'in_preparation', 'partially_ready', 'ready'].includes(status.value) &&
        can('orders.cancel'),
);
const canPrioritize = computed(() => !finished.value && can('orders.prioritize'));

async function send(path: string, method: 'POST' | 'PUT', body?: Record<string, string>): Promise<void> {
    const result = await action.run(() =>
        apiFetch<{ data: StaffOrder }>(`/establishments/${establishment.value?.id}/orders/${props.order.id}${path}`, {
            method,
            body,
        }),
    );
    if (result) {
        pending.value = null;
        reason.value = '';
        emit('updated', result.data);
    }
}

function confirmReason(): void {
    const body = { reason: reason.value.trim() };
    switch (pending.value) {
        case 'reject':
            return void send('/reject', 'POST', body);
        case 'hold':
            return void send('/hold', 'POST', body);
        case 'cancel':
            return void send('/cancel', 'POST', body);
        case 'urgent':
        case 'normal':
            return void send('/priority', 'PUT', { ...body, priority: pending.value });
    }
}

const visibleToCustomer = computed(() => pending.value === 'reject' || pending.value === 'cancel');

function ticketLabel(ticketStatus: string): string {
    if (ticketStatus === 'ready') return t('pro.kds.ready');
    if (ticketStatus === 'cancelled') return t('client.itemStatus.cancelled');
    return t(`pro.kds.columns.${ticketStatus}`);
}

function historyLabel(h: StaffOrder['history'][number]): string {
    if (h.kind === 'status_changed') return t(`client.status.${h.to_status}`);
    if (h.kind === 'priority_changed') {
        const to = h.details?.to === 1 ? 'urgent' : 'normal';
        return `${t('pro.board.historyKinds.priority_changed')} : ${t(`pro.board.priority.${to}`)}`;
    }
    if (h.kind === 'late_warning' || h.kind === 'late_alert') {
        return t(`pro.board.historyKinds.${h.kind}`, { n: Number(h.details?.minutes ?? 0) });
    }
    return t(`pro.board.historyKinds.${h.kind}`);
}
</script>

<template>
    <section class="card space-y-4" data-testid="order-detail">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">{{ t('pro.orders.details', { number: order.number }) }}</h2>
                <p class="text-sm text-stone-600">
                    {{ order.table?.name ?? t('common.none') }}
                    <template v-if="order.table"> · {{ order.table.area }}</template>
                    · {{ t('pro.board.received', { time: d(new Date(order.submitted_at), 'time') }) }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span v-if="order.priority === 'urgent'" class="badge bg-red-600 text-white">{{
                    t('pro.board.urgent')
                }}</span>
                <span class="badge bg-teal-100 text-teal-900" data-testid="detail-status">{{
                    t(`client.status.${order.status}`)
                }}</span>
                <button type="button" class="btn-secondary" @click="emit('close')">{{ t('pro.orders.close') }}</button>
            </div>
        </div>

        <!-- Décisions (R86 à R90) -->
        <div v-if="!pending" class="flex flex-wrap gap-2">
            <button
                v-if="canAccept"
                type="button"
                class="btn-primary"
                data-testid="accept-order"
                :disabled="action.busy.value"
                @click="send('/accept', 'POST')"
            >
                {{ t('pro.board.accept') }}
            </button>
            <button
                v-if="canAccept"
                type="button"
                class="btn-secondary"
                data-testid="reject-order"
                @click="pending = 'reject'"
            >
                {{ t('pro.board.reject') }}
            </button>
            <button
                v-if="canHold"
                type="button"
                class="btn-secondary"
                data-testid="hold-order"
                @click="pending = 'hold'"
            >
                {{ t('pro.board.hold') }}
            </button>
            <button
                v-if="canResume"
                type="button"
                class="btn-primary"
                data-testid="resume-order"
                :disabled="action.busy.value"
                @click="send('/resume', 'POST')"
            >
                {{ t('pro.board.resume') }}
            </button>
            <button
                v-if="canPrioritize"
                type="button"
                class="btn-secondary"
                data-testid="priority-order"
                @click="pending = order.priority === 'urgent' ? 'normal' : 'urgent'"
            >
                {{ order.priority === 'urgent' ? t('pro.board.markNormal') : t('pro.board.markUrgent') }}
            </button>
            <button
                v-if="canCancel"
                type="button"
                class="btn-danger"
                data-testid="cancel-order"
                @click="pending = 'cancel'"
            >
                {{ t('pro.board.cancel') }}
            </button>
        </div>

        <form
            v-else
            class="space-y-2 rounded-lg bg-stone-50 p-3"
            data-testid="reason-form"
            @submit.prevent="confirmReason"
        >
            <label class="block">
                <span class="label">{{ t('pro.board.reason') }}</span>
                <input
                    v-model="reason"
                    class="input"
                    maxlength="255"
                    minlength="3"
                    required
                    data-testid="reason-input"
                    autocomplete="off"
                />
            </label>
            <p class="hint">{{ visibleToCustomer ? t('pro.board.reasonVisible') : t('pro.board.reasonTraced') }}</p>
            <p v-if="action.errorFor('reason')" class="text-sm text-red-700">{{ action.errorFor('reason') }}</p>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary" data-testid="confirm-reason" :disabled="action.busy.value">
                    {{ t('pro.board.confirm') }}
                </button>
                <button type="button" class="btn-secondary" @click="pending = null">{{ t('pro.board.back') }}</button>
            </div>
        </form>
        <p v-if="action.message.value" class="alert-error" role="alert">{{ action.message.value }}</p>

        <p v-if="order.assignment?.name" class="text-sm" data-testid="detail-assignment">
            {{ t('pro.service.assignedTo', { name: order.assignment.name }) }}
        </p>
        <ul v-if="order.issues.length" class="space-y-1" data-testid="detail-issues">
            <li
                v-for="issue in order.issues"
                :key="issue.id"
                :class="[
                    'rounded p-2 text-sm',
                    issue.status === 'open' ? 'bg-red-50 text-red-900' : 'bg-stone-50 text-stone-600',
                ]"
            >
                <strong>{{ t('pro.service.openIssue', { kind: t(`pro.service.issueKinds.${issue.kind}`) }) }}</strong>
                <template v-if="issue.item_name"> · {{ translated(issue.item_name, locale) }}</template>
                <span v-if="issue.note"> — « {{ issue.note }} »</span>
                <span v-if="issue.reported_by" class="text-xs">
                    ({{ t('pro.board.by', { name: issue.reported_by }) }})</span
                >
                <span v-if="issue.status === 'resolved'" class="block text-xs">
                    {{ t('pro.service.resolvedBy', { name: issue.resolved_by ?? '' }) }}
                    <template v-if="issue.resolution_note"> : {{ issue.resolution_note }}</template>
                </span>
            </li>
        </ul>

        <div v-if="order.tickets.length" class="flex flex-wrap gap-2 text-sm">
            <span v-for="ticket in order.tickets" :key="ticket.id" class="badge bg-stone-100 text-stone-800">
                {{ ticket.station_name }} · {{ ticketLabel(ticket.status) }}
            </span>
        </div>

        <ul class="divide-y divide-stone-200">
            <li v-for="item in order.items" :key="item.id" class="flex justify-between gap-3 py-2">
                <span>
                    <strong :class="{ 'line-through': item.status === 'cancelled' }"
                        >{{ item.quantity }} × {{ translated(item.name, locale) }}</strong
                    >
                    <span class="ml-2 text-xs text-stone-600">{{ t(`client.itemStatus.${item.status}`) }}</span>
                    <span v-if="item.options.length" class="block text-sm text-stone-600">
                        {{ item.options.map((o) => translated(o.name, locale)).join(', ') }}
                    </span>
                    <span v-if="item.note" class="block text-sm font-medium text-amber-900">« {{ item.note }} »</span>
                </span>
                <span class="whitespace-nowrap">{{ money(item.line_total) }}</span>
            </li>
        </ul>
        <dl class="grid gap-1 text-sm">
            <div class="flex justify-between">
                <dt>{{ t('pro.orders.subtotal') }}</dt>
                <dd>{{ money(order.subtotal) }}</dd>
            </div>
            <div class="flex justify-between text-stone-600">
                <dt>{{ order.prices_include_tax ? t('pro.orders.taxIncluded') : t('pro.orders.taxAdded') }}</dt>
                <dd>{{ money(order.tax_total) }}</dd>
            </div>
            <div class="flex justify-between text-base font-bold">
                <dt>{{ t('pro.orders.total') }}</dt>
                <dd>{{ money(order.total) }}</dd>
            </div>
        </dl>
        <dl class="grid gap-2 sm:grid-cols-3">
            <div>
                <dt class="label">{{ t('pro.orders.customer') }}</dt>
                <dd>{{ order.customer_name ?? t('common.none') }}</dd>
            </div>
            <div>
                <dt class="label">{{ t('pro.orders.phone') }}</dt>
                <dd>{{ order.customer_phone ?? t('common.none') }}</dd>
            </div>
            <div>
                <dt class="label">{{ t('pro.orders.note') }}</dt>
                <dd>{{ order.customer_note ?? t('common.none') }}</dd>
            </div>
        </dl>
        <div v-if="can('customers.erase')" class="rounded-lg bg-stone-50 p-3 text-sm" data-testid="erase-customer">
            <p v-if="erased" class="mb-2 text-emerald-800" role="status" data-testid="erase-done">
                {{ t('pro.orders.erase.done', { n: erased.orders_in_scope ?? 0 }, erased.orders_in_scope ?? 0) }}
            </p>
            <button
                v-if="!erasing"
                type="button"
                class="text-red-800 underline"
                data-testid="erase-start"
                @click="
                    erasing = true;
                    erased = null;
                "
            >
                {{ t('pro.orders.erase.start') }}
            </button>
            <form v-else class="space-y-2" @submit.prevent="confirmErase">
                <p>{{ t('pro.orders.erase.explain') }}</p>
                <label class="block">
                    <span class="label">{{ t('pro.orders.erase.reason') }}</span>
                    <input
                        v-model="eraseReason"
                        class="input"
                        minlength="5"
                        maxlength="255"
                        required
                        data-testid="erase-reason"
                    />
                </label>
                <label v-if="order.customer_phone" class="flex items-center gap-2">
                    <input v-model="eraseSamePhone" type="checkbox" data-testid="erase-same-phone" />
                    {{ t('pro.orders.erase.samePhone') }}
                </label>
                <p v-if="erase.message.value" class="alert-error" role="alert">{{ erase.message.value }}</p>
                <p v-if="erase.errorFor('reason')" class="text-red-700">{{ erase.errorFor('reason') }}</p>
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="btn-danger"
                        :disabled="erase.busy.value || eraseReason.trim().length < 5"
                        data-testid="erase-confirm"
                    >
                        {{ t('pro.orders.erase.confirm') }}
                    </button>
                    <button type="button" class="btn-secondary" @click="erasing = false">
                        {{ t('common.cancel') }}
                    </button>
                </div>
            </form>
        </div>
        <div>
            <h3 class="label">{{ t('pro.orders.history') }}</h3>
            <ol class="mt-1 space-y-1 text-sm" data-testid="order-history">
                <li v-for="(h, i) in order.history" :key="i">
                    {{ d(new Date(h.created_at), 'short') }} — {{ historyLabel(h) }}
                    <span class="text-stone-500"
                        >({{
                            h.actor_name
                                ? t('pro.board.by', { name: h.actor_name })
                                : t(`pro.orders.actors.${h.actor_type}`)
                        }})</span
                    >
                    <span v-if="h.reason"> : {{ h.reason }}</span>
                </li>
            </ol>
        </div>
    </section>
</template>
