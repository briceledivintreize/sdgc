<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import LiveBadge from '@shared/components/LiveBadge.vue';
import { translated } from '@shared/money';
import { useAlertSound } from '@shared/sound';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import { useNow, useStaffLive } from '../../composables/useStaffLive';
import { clockOffset, elapsedMinutes, newIds } from '../../operations';
import { useAuthStore } from '../../stores/auth';
import type { FloorOverview, IssueKind, ServiceBoard, ServiceOrder, ServiceRequestRow, TableStatus } from '../../types';

/**
 * Service en salle (cahier §5.2, §7.5, §16.3 ; R109 à R127) : demandes des clients,
 * commandes à servir (table et zone en évidence), plan de salle, livraisons récentes.
 * Tablette d'abord ; mises à jour en temps réel sur le canal de la salle.
 */
const FLOOR_EVENTS = [
    'OrderSubmitted',
    'OrderAccepted',
    'OrderStatusChanged',
    'OrderItemStatusChanged',
    'OrderPriorityChanged',
    'OrderLate',
    'DeliveryAssigned',
    'OrderDelivered',
    'OrderIssueReported',
    'OrderIssueResolved',
    'CustomerRequestReceived',
    'ServiceRequestUpdated',
    'TableSessionOpened',
    'TableSessionClosed',
    'TableStatusChanged',
];

const { t, d, locale } = useI18n();
const auth = useAuthStore();
const { establishment, can } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);

const board = ref<ServiceBoard | null>(null);
const requests = ref<{ pending: ServiceRequestRow[]; recent: ServiceRequestRow[] }>({ pending: [], recent: [] });
const floor = ref<FloorOverview['data']>([]);
const offset = ref(0);
const action = useSubmit();
const now = useNow();
const sound = useAlertSound(`sgdc.sound.service.${establishment.value?.id ?? ''}`);
const issueForm = reactive<{ orderId: string | null; kind: IssueKind; itemId: string; note: string }>({
    orderId: null,
    kind: 'missing',
    itemId: '',
    note: '',
});
const assignTarget = reactive<Record<string, string>>({});
let knownReady: Set<string> | null = null;
let knownRequests: Set<string> | null = null;

async function resync(): Promise<boolean> {
    try {
        const [service, reqs, plan] = await Promise.all([
            apiFetch<ServiceBoard>(`${base.value}/service/orders`),
            apiFetch<{ data: { pending: ServiceRequestRow[]; recent: ServiceRequestRow[] } }>(
                `${base.value}/service-requests`,
            ),
            apiFetch<FloorOverview>(`${base.value}/floor/overview`),
        ]);
        board.value = service;
        requests.value = reqs.data;
        floor.value = plan.data;
        offset.value = clockOffset(service.meta.server_time);

        // R103 : un son quand une commande devient à servir ou qu'un client appelle.
        const readyIds = service.data.to_serve.filter((o) => o.ready_items.length > 0);
        const fresh = newIds(knownReady, readyIds).length + newIds(knownRequests, reqs.data.pending).length;
        if (fresh > 0) sound.play();
        knownReady = new Set(readyIds.map((o) => o.id));
        knownRequests = new Set(reqs.data.pending.map((r) => r.id));
        return true;
    } catch {
        return false;
    }
}

const live = useStaffLive({
    channel: () => (establishment.value ? `establishment.${establishment.value.id}.floor` : null),
    resync,
    events: FLOOR_EVENTS,
});
onBeforeUnmount(() => sound.dispose());

async function act(path: string, body?: Record<string, unknown>): Promise<void> {
    await action.run(() => apiFetch(`${base.value}${path}`, { method: 'POST', body }));
    // Succès ou refus (un collègue a été plus rapide) : l'écran se resynchronise.
    await live.refresh();
}

async function sendIssue(): Promise<void> {
    if (!issueForm.orderId) return;
    await act(`/orders/${issueForm.orderId}/issues`, {
        kind: issueForm.kind,
        item_id: issueForm.itemId || null,
        note: issueForm.note,
    });
    if (!action.message.value) issueForm.orderId = null;
}

function openIssue(order: ServiceOrder): void {
    Object.assign(issueForm, { orderId: order.id, kind: 'missing', itemId: '', note: '' });
}

const meId = computed(() => auth.user?.id ?? null);
const mine = (o: ServiceOrder) => o.assignment?.user_id === meId.value;
const minutes = (iso: string | null) => (iso ? elapsedMinutes(iso, now.value, offset.value) : 0);

const statusStyle: Record<TableStatus, string> = {
    available: 'bg-emerald-50 ring-emerald-300',
    occupied: 'bg-amber-50 ring-amber-300',
    reserved: 'bg-sky-50 ring-sky-300',
    cleaning: 'bg-violet-50 ring-violet-300',
    out_of_service: 'bg-stone-100 ring-stone-300',
};
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-lg font-semibold">{{ t('pro.service.title') }}</h2>
                <LiveBadge :state="live.state.value" :last-synced-at="live.lastSyncedAt.value" />
            </div>
            <label class="flex min-h-11 items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    class="size-5"
                    :checked="sound.enabled.value"
                    @change="sound.setEnabled(($event.target as HTMLInputElement).checked)"
                />
                {{ t('pro.board.sound') }}
            </label>
        </div>
        <p v-if="action.message.value" class="alert-error" role="alert">{{ action.message.value }}</p>

        <!-- Demandes des clients (D5, R119 à R122) -->
        <section class="space-y-2" data-testid="service-requests">
            <h3 class="font-semibold">{{ t('pro.service.requests') }}</h3>
            <p v-if="requests.pending.length === 0" class="text-sm text-stone-500">{{ t('pro.service.noRequests') }}</p>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="r in requests.pending"
                    :key="r.id"
                    :class="['card space-y-2 p-3', r.status === 'open' ? 'ring-2 ring-amber-500' : '']"
                    data-testid="service-request"
                    :data-status="r.status"
                >
                    <div class="flex items-start justify-between gap-2">
                        <strong class="text-xl">{{ r.table?.name }}</strong>
                        <span class="text-sm text-stone-500">{{ r.table?.area }}</span>
                    </div>
                    <p class="font-medium">{{ t(`pro.service.requestTypes.${r.type}`) }}</p>
                    <p v-if="r.note" class="text-sm text-amber-900">« {{ r.note }} »</p>
                    <p class="text-xs text-stone-500">
                        {{ t(`pro.service.requestStatus.${r.status}`) }}
                        <template v-if="r.acknowledged_by">
                            {{ t('pro.service.ackBy', { name: r.acknowledged_by }) }}
                        </template>
                        · {{ t('pro.service.since', { n: minutes(r.created_at) }) }}
                    </p>
                    <div v-if="can('service_requests.handle')" class="flex gap-2">
                        <button
                            v-if="r.status === 'open'"
                            type="button"
                            class="btn-secondary"
                            data-testid="request-acknowledge"
                            :disabled="action.busy.value"
                            @click="act(`/service-requests/${r.id}/acknowledge`)"
                        >
                            {{ t('pro.service.acknowledge') }}
                        </button>
                        <button
                            type="button"
                            class="btn-primary"
                            data-testid="request-resolve"
                            :disabled="action.busy.value"
                            @click="act(`/service-requests/${r.id}/resolve`)"
                        >
                            {{ t('pro.service.done') }}
                        </button>
                    </div>
                </article>
            </div>
        </section>

        <!-- Commandes à servir (R109 à R118) -->
        <section class="space-y-2" data-testid="to-serve">
            <h3 class="font-semibold">{{ t('pro.service.toServe') }}</h3>
            <p v-if="board && board.data.to_serve.length === 0" class="text-sm text-stone-500">
                {{ t('pro.service.nothingToServe') }}
            </p>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="o in board?.data.to_serve ?? []"
                    :key="o.id"
                    :class="['card space-y-2 p-3', o.priority === 'urgent' ? 'ring-2 ring-red-600' : '']"
                    data-testid="service-order"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span>
                            <span class="block text-3xl font-bold" data-testid="service-table">{{
                                o.table?.name
                            }}</span>
                            <span class="text-sm text-stone-600">{{ o.table?.area }}</span>
                        </span>
                        <span class="text-right">
                            <span class="block text-lg font-semibold">{{ o.number }}</span>
                            <span class="text-xs text-stone-500">{{ t(`client.status.${o.status}`) }}</span>
                        </span>
                    </div>
                    <p class="text-sm" data-testid="service-assignment">
                        <template v-if="o.assignment?.name">
                            {{ t('pro.service.assignedTo', { name: o.assignment.name }) }}
                            <span v-if="o.assignment.status === 'picked_up'" class="badge bg-sky-100 text-sky-900">{{
                                t('pro.service.pickedUp')
                            }}</span>
                        </template>
                        <span v-else class="text-stone-500">{{ t('pro.service.unassigned') }}</span>
                    </p>
                    <p v-if="o.customer_note" class="rounded bg-amber-50 p-2 text-sm text-amber-900">
                        ✎ {{ o.customer_note }}
                    </p>

                    <ul class="divide-y divide-stone-200">
                        <li
                            v-for="item in o.ready_items"
                            :key="item.id"
                            class="flex items-start justify-between gap-2 py-2"
                            data-testid="ready-item"
                        >
                            <span>
                                <strong>{{ item.quantity }} × {{ translated(item.name, locale) }}</strong>
                                <span class="ml-1 text-xs text-stone-500">{{ item.station_name }}</span>
                                <span v-if="item.options.length" class="block text-sm text-stone-600">
                                    {{ item.options.map((x) => translated(x.name, locale)).join(', ') }}
                                </span>
                                <span class="block text-xs text-emerald-800">{{
                                    t('pro.service.readySince', { n: minutes(item.ready_at) })
                                }}</span>
                            </span>
                            <button
                                v-if="board?.meta.can_serve"
                                type="button"
                                class="btn-secondary shrink-0"
                                data-testid="serve-line"
                                :disabled="action.busy.value"
                                @click="act(`/orders/${o.id}/deliver`, { item_ids: [item.id] })"
                            >
                                {{ t('pro.service.serveLine') }}
                            </button>
                        </li>
                        <li
                            v-for="item in o.other_items.filter((x) => !['delivered', 'cancelled'].includes(x.status))"
                            :key="item.id"
                            class="py-2 text-sm text-stone-500"
                            data-testid="preparing-item"
                        >
                            {{ item.quantity }} × {{ translated(item.name, locale) }} ·
                            {{ t('pro.service.stillPreparing') }}
                        </li>
                    </ul>

                    <ul v-if="o.issues.length" class="space-y-1">
                        <li
                            v-for="issue in o.issues"
                            :key="issue.id"
                            class="flex items-start justify-between gap-2 rounded bg-red-50 p-2 text-sm text-red-900"
                            data-testid="service-issue"
                        >
                            <span>
                                <strong>{{
                                    t('pro.service.openIssue', { kind: t(`pro.service.issueKinds.${issue.kind}`) })
                                }}</strong>
                                <template v-if="issue.item_name"> · {{ translated(issue.item_name, locale) }}</template>
                                <span v-if="issue.note" class="block">« {{ issue.note }} »</span>
                            </span>
                            <button
                                v-if="board?.meta.can_serve"
                                type="button"
                                class="btn-secondary shrink-0"
                                data-testid="resolve-issue"
                                @click="act(`/order-issues/${issue.id}/resolve`)"
                            >
                                {{ t('pro.service.resolve') }}
                            </button>
                        </li>
                    </ul>

                    <div v-if="board?.meta.can_serve" class="flex flex-wrap gap-2">
                        <button
                            v-if="!mine(o)"
                            type="button"
                            class="btn-secondary"
                            data-testid="take-order"
                            :disabled="action.busy.value"
                            @click="act(`/orders/${o.id}/assign`)"
                        >
                            {{ t('pro.service.takeIt') }}
                        </button>
                        <button
                            v-if="o.ready_items.length && o.assignment?.status !== 'picked_up'"
                            type="button"
                            class="btn-secondary"
                            data-testid="pick-up"
                            :disabled="action.busy.value"
                            @click="act(`/orders/${o.id}/pick-up`)"
                        >
                            {{ t('pro.service.pickUp') }}
                        </button>
                        <button
                            v-if="o.ready_items.length"
                            type="button"
                            class="btn-primary"
                            data-testid="serve-all"
                            :disabled="action.busy.value"
                            @click="act(`/orders/${o.id}/deliver`)"
                        >
                            {{ t('pro.service.serveAll') }}
                        </button>
                        <button type="button" class="btn-secondary" data-testid="report-issue" @click="openIssue(o)">
                            {{ t('pro.service.report') }}
                        </button>
                    </div>
                    <label v-if="board?.meta.can_assign" class="flex items-center gap-2 text-sm">
                        <span>{{ t('pro.service.assignTo') }}</span>
                        <select v-model="assignTarget[o.id]" class="input w-auto" data-testid="assign-select">
                            <option value="" />
                            <option v-for="w in board.meta.waiters" :key="w.user_id" :value="w.user_id">
                                {{ w.name }}
                            </option>
                        </select>
                        <button
                            type="button"
                            class="btn-secondary"
                            :disabled="!assignTarget[o.id] || action.busy.value"
                            data-testid="assign-confirm"
                            @click="act(`/orders/${o.id}/assign`, { user_id: assignTarget[o.id] })"
                        >
                            {{ t('pro.board.confirm') }}
                        </button>
                    </label>

                    <form
                        v-if="issueForm.orderId === o.id"
                        class="space-y-2 rounded-lg bg-stone-50 p-3"
                        data-testid="issue-form"
                        @submit.prevent="sendIssue"
                    >
                        <select v-model="issueForm.kind" class="input" :aria-label="t('pro.service.report')">
                            <option v-for="k in ['missing', 'wrong', 'other'] as const" :key="k" :value="k">
                                {{ t(`pro.service.issueKinds.${k}`) }}
                            </option>
                        </select>
                        <select v-model="issueForm.itemId" class="input" :aria-label="t('pro.service.issueItem')">
                            <option value="">{{ t('pro.service.wholeOrder') }}</option>
                            <option
                                v-for="item in [...o.ready_items, ...o.other_items]"
                                :key="item.id"
                                :value="item.id"
                            >
                                {{ item.quantity }} × {{ translated(item.name, locale) }}
                            </option>
                        </select>
                        <input
                            v-model="issueForm.note"
                            class="input"
                            maxlength="200"
                            :placeholder="t('pro.service.issueNote')"
                            data-testid="issue-note"
                        />
                        <div class="flex gap-2">
                            <button
                                type="submit"
                                class="btn-primary"
                                data-testid="issue-send"
                                :disabled="action.busy.value"
                            >
                                {{ t('pro.service.send') }}
                            </button>
                            <button type="button" class="btn-secondary" @click="issueForm.orderId = null">
                                {{ t('pro.service.cancel') }}
                            </button>
                        </div>
                    </form>
                </article>
            </div>
        </section>

        <!-- Plan de salle (R126) -->
        <section class="space-y-3" data-testid="floor-plan">
            <h3 class="font-semibold">{{ t('pro.service.plan') }}</h3>
            <p v-if="floor.length === 0" class="text-sm text-stone-500">{{ t('pro.service.noTables') }}</p>
            <div v-for="area in floor" :key="area.id" class="space-y-2">
                <h4 class="text-sm font-semibold text-stone-600">{{ area.name }}</h4>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                    <div
                        v-for="table in area.tables"
                        :key="table.id"
                        :class="['rounded-lg p-2 ring-1', statusStyle[table.status]]"
                        :data-testid="`plan-table-${table.display_name}`"
                        :data-status="table.status"
                    >
                        <div class="flex items-center justify-between">
                            <strong class="text-lg">{{ table.display_name }}</strong>
                            <span class="text-xs">{{ t(`pro.floor.statuses.${table.status}`) }}</span>
                        </div>
                        <p v-for="s in table.sessions" :key="s.id" class="text-xs text-stone-600">
                            {{ t('pro.floor.openedAt', { time: d(new Date(s.opened_at), 'time') }) }}
                            <template v-if="s.guest_count">
                                · {{ t('pro.service.guests', { n: s.guest_count }, s.guest_count) }}
                            </template>
                            <template v-if="s.responsible"> · {{ s.responsible }}</template>
                        </p>
                        <div class="mt-1 flex flex-wrap gap-1 text-xs">
                            <span v-if="table.activity.active_orders" class="badge bg-stone-200 text-stone-800">{{
                                t(
                                    'pro.service.activeOrders',
                                    { n: table.activity.active_orders },
                                    table.activity.active_orders,
                                )
                            }}</span>
                            <span
                                v-if="table.activity.ready_items"
                                class="badge bg-emerald-600 text-white"
                                data-testid="plan-ready"
                                >{{ t('pro.service.readyItems', { n: table.activity.ready_items }) }}</span
                            >
                            <span
                                v-for="r in table.requests"
                                :key="r.id"
                                class="badge bg-amber-500 text-white"
                                data-testid="plan-request"
                                >{{ t(`pro.service.requestTypes.${r.type}`) }}</span
                            >
                            <span v-if="table.activity.open_issues" class="badge bg-red-600 text-white">!</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Historique des livraisons (R110) -->
        <section v-if="board?.data.delivered.length" class="space-y-2">
            <h3 class="font-semibold">{{ t('pro.service.delivered') }}</h3>
            <ul class="card divide-y divide-stone-200 p-0 text-sm" data-testid="delivered-list">
                <li v-for="o in board.data.delivered" :key="o.id" class="flex justify-between gap-2 px-3 py-2">
                    <span
                        ><strong>{{ o.number }}</strong> · {{ o.table?.name }} · {{ o.table?.area }}</span
                    >
                    <span class="text-stone-600">
                        <template v-if="o.delivered_at">{{
                            t('pro.service.servedAt', { time: d(new Date(o.delivered_at), 'time') })
                        }}</template>
                        <template v-if="o.delivered_by"> {{ t('pro.service.by', { name: o.delivered_by }) }}</template>
                    </span>
                </li>
            </ul>
        </section>
    </div>
</template>
