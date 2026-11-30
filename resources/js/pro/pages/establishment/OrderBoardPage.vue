<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import LiveBadge from '@shared/components/LiveBadge.vue';
import { useAlertSound } from '@shared/sound';
import OrderDetailPanel from '../../components/OrderDetailPanel.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import { useNow, useStaffLive } from '../../composables/useStaffLive';
import {
    LATE_CANDIDATE_STATUSES,
    byOperationalPriority,
    clockOffset,
    columnFor,
    elapsedMinutes,
    lateLevel,
    newIds,
    type BoardColumn,
} from '../../operations';
import type { OperationsMeta, OrderBoard, StaffOrder, StaffOrderSummary } from '../../types';

/**
 * Tableau des commandes en temps réel (cahier §7.3, §16.3 ; R86 à R92, R102, R103).
 * L'écran fait foi : chaque événement reçu déclenche un rechargement par l'API.
 */
const COLUMNS: BoardColumn[] = ['incoming', 'preparing', 'ready', 'done'];

const { t, d } = useI18n();
const { establishment, can } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);

const active = ref<StaffOrderSummary[]>([]);
const recent = ref<StaffOrderSummary[]>([]);
const meta = ref<OperationsMeta>({ server_time: '', late_warning_minutes: 10, late_alert_minutes: 20 });
const offset = ref(0);
const areaFilter = ref('');
const stationFilter = ref('');
const selected = ref<StaffOrder | null>(null);
const loadError = ref<string | null>(null);
const detail = useSubmit();
const quick = useSubmit();
const now = useNow();
const sound = useAlertSound(`sgdc.sound.board.${establishment.value?.id ?? ''}`);
let knownIncoming: Set<string> | null = null;

async function resync(): Promise<boolean> {
    try {
        const board = await apiFetch<OrderBoard>(`${base.value}/orders/board`);
        active.value = board.data.active;
        recent.value = board.data.recent;
        meta.value = board.meta;
        offset.value = clockOffset(board.meta.server_time);
        loadError.value = null;

        // R103 : un son pour chaque nouvelle commande à accepter (jamais au premier chargement).
        const incoming = board.data.active.filter((o) => o.status === 'submitted');
        if (newIds(knownIncoming, incoming).length > 0) sound.play();
        knownIncoming = new Set(incoming.map((o) => o.id));

        if (selected.value) {
            const current = [...board.data.active, ...board.data.recent].find((o) => o.id === selected.value?.id);
            if (current && current.version !== selected.value.version) void open(current.id);
        }
        return true;
    } catch {
        return false;
    }
}

const live = useStaffLive({
    channel: () => (establishment.value ? `establishment.${establishment.value.id}.orders` : null),
    resync,
});

onBeforeUnmount(() => sound.dispose());

async function open(orderId: string): Promise<void> {
    const result = await detail.run(() => apiFetch<{ data: StaffOrder }>(`${base.value}/orders/${orderId}`));
    if (result) selected.value = result.data;
}

async function quickAccept(order: StaffOrderSummary): Promise<void> {
    const result = await quick.run(() =>
        apiFetch<{ data: StaffOrder }>(`${base.value}/orders/${order.id}/accept`, { method: 'POST' }),
    );
    // Accepté, ou déjà traité par un collègue (409) : l'écran se resynchronise dans les deux cas.
    if (result && selected.value?.id === order.id) selected.value = result.data;
    await live.refresh();
}

function onUpdated(order: StaffOrder): void {
    selected.value = order;
    void live.refresh();
}

const areas = computed(() => {
    const map = new Map<string, string>();
    for (const o of [...active.value, ...recent.value]) if (o.table) map.set(o.table.area_id, o.table.area);
    return [...map.entries()].sort((a, b) => a[1].localeCompare(b[1]));
});
const stations = computed(() => {
    const map = new Map<string, string>();
    for (const o of active.value)
        for (const tk of o.tickets) if (tk.station_id) map.set(tk.station_id, tk.station_name);
    return [...map.entries()].sort((a, b) => a[1].localeCompare(b[1]));
});

function visible(o: StaffOrderSummary): boolean {
    if (areaFilter.value && o.table?.area_id !== areaFilter.value) return false;
    if (stationFilter.value && !o.tickets.some((tk) => tk.station_id === stationFilter.value)) return false;
    return true;
}

const columns = computed(() => {
    const grouped: Record<BoardColumn, StaffOrderSummary[]> = { incoming: [], preparing: [], ready: [], done: [] };
    for (const o of active.value.filter(visible)) grouped[columnFor(o.status)].push(o);
    for (const key of ['incoming', 'preparing', 'ready'] as const) grouped[key].sort(byOperationalPriority);
    grouped.done = recent.value.filter(visible);
    return grouped;
});

const minutes = (o: StaffOrderSummary) => elapsedMinutes(o.submitted_at, now.value, offset.value);
const late = (o: StaffOrderSummary) =>
    lateLevel(o.late, minutes(o), meta.value, LATE_CANDIDATE_STATUSES.includes(o.status));

const lateStyles = { warning: 'ring-2 ring-amber-500', alert: 'ring-2 ring-red-600' } as const;
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-lg font-semibold">{{ t('pro.board.title') }}</h2>
                <LiveBadge :state="live.state.value" :last-synced-at="live.lastSyncedAt.value" />
            </div>
            <div class="flex flex-wrap items-center gap-3 text-sm">
                <label class="flex min-h-11 items-center gap-2">
                    <input
                        type="checkbox"
                        class="size-5"
                        :checked="sound.enabled.value"
                        data-testid="board-sound"
                        @change="sound.setEnabled(($event.target as HTMLInputElement).checked)"
                    />
                    {{ t('pro.board.sound') }}
                </label>
                <span v-if="sound.enabled.value && !sound.unlocked.value" class="hint">{{
                    t('pro.board.soundLocked')
                }}</span>
                <RouterLink :to="{ name: 'establishment.stations' }" class="btn-secondary">{{
                    t('pro.board.stations')
                }}</RouterLink>
                <RouterLink :to="{ name: 'establishment.orders.history' }" class="btn-secondary">{{
                    t('pro.board.history')
                }}</RouterLink>
            </div>
        </div>

        <div class="flex flex-wrap gap-3">
            <label class="block">
                <span class="label">{{ t('pro.board.area') }}</span>
                <select v-model="areaFilter" class="input" data-testid="board-area-filter">
                    <option value="">{{ t('pro.board.all') }}</option>
                    <option v-for="[id, name] in areas" :key="id" :value="id">{{ name }}</option>
                </select>
            </label>
            <label class="block">
                <span class="label">{{ t('pro.board.station') }}</span>
                <select v-model="stationFilter" class="input">
                    <option value="">{{ t('pro.board.all') }}</option>
                    <option v-for="[id, name] in stations" :key="id" :value="id">{{ name }}</option>
                </select>
            </label>
        </div>

        <p v-if="loadError" class="alert-error" role="alert">{{ loadError }}</p>
        <p v-if="quick.message.value" class="alert-error" role="alert">{{ quick.message.value }}</p>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <section v-for="column in COLUMNS" :key="column" class="space-y-2" :data-testid="`board-column-${column}`">
                <h3 class="flex items-center justify-between text-sm font-semibold text-stone-700">
                    {{ t(`pro.board.columns.${column}`) }}
                    <span class="badge bg-stone-200 text-stone-800">{{ columns[column].length }}</span>
                </h3>
                <p v-if="columns[column].length === 0" class="text-sm text-stone-500">{{ t('pro.board.empty') }}</p>
                <article
                    v-for="o in columns[column]"
                    :key="o.id"
                    :class="['card cursor-pointer space-y-1 p-3', late(o) ? lateStyles[late(o)!] : '']"
                    data-testid="board-card"
                    :data-status="o.status"
                    @click="open(o.id)"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-2xl font-bold" data-testid="board-number">{{ o.number }}</span>
                        <span class="text-right text-sm">
                            <strong>{{ o.table?.name ?? t('common.none') }}</strong>
                            <span v-if="o.table" class="block text-stone-500">{{ o.table.area }}</span>
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1 text-xs">
                        <span v-if="o.priority === 'urgent'" class="badge bg-red-600 text-white">{{
                            t('pro.board.urgent')
                        }}</span>
                        <span
                            v-if="late(o)"
                            :class="[
                                'badge',
                                late(o) === 'alert' ? 'bg-red-100 text-red-900' : 'bg-amber-100 text-amber-900',
                            ]"
                            data-testid="board-late"
                            >{{ t(`pro.board.late.${late(o)}`) }}</span
                        >
                        <span class="badge bg-teal-100 text-teal-900">{{ t(`client.status.${o.status}`) }}</span>
                        <span v-if="o.is_test" class="badge bg-red-100 text-red-800">{{ t('pro.orders.test') }}</span>
                    </div>
                    <p class="text-sm text-stone-600">
                        {{ d(new Date(o.submitted_at), 'time') }} · {{ t('pro.board.minutes', { n: minutes(o) }) }} ·
                        {{ t('pro.board.items', { n: o.items_count }, o.items_count) }}
                        <template v-if="o.customer_name"> · {{ o.customer_name }}</template>
                    </p>
                    <p v-if="o.customer_note || o.has_item_notes" class="text-sm font-medium text-amber-900">
                        ✎ {{ o.customer_note ?? t('pro.board.notes') }}
                    </p>
                    <p v-if="o.assignment?.name" class="text-xs text-stone-600" data-testid="board-assignment">
                        {{ t('pro.service.assignedTo', { name: o.assignment.name }) }}
                    </p>
                    <p v-if="o.open_issues" class="text-xs font-semibold text-red-800" data-testid="board-issue">
                        ⚠ {{ t('pro.service.report') }} ({{ o.open_issues }})
                    </p>
                    <p v-if="o.stations.length" class="text-xs text-stone-500" data-testid="board-stations">
                        {{ o.stations.join(' · ') }}
                    </p>
                    <button
                        v-if="o.status === 'submitted' && can('orders.accept')"
                        type="button"
                        class="btn-primary w-full"
                        data-testid="quick-accept"
                        :disabled="quick.busy.value"
                        @click.stop="quickAccept(o)"
                    >
                        {{ t('pro.board.accept') }}
                    </button>
                </article>
            </section>
        </div>

        <p v-if="detail.message.value" class="alert-error" role="alert">{{ detail.message.value }}</p>
        <OrderDetailPanel v-if="selected" :order="selected" @updated="onUpdated" @close="selected = null" />
    </div>
</template>
