<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { ApiError, apiFetch } from '@shared/api';
import LiveBadge from '@shared/components/LiveBadge.vue';
import { translated } from '@shared/money';
import { useAlertSound } from '@shared/sound';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import { useNow, useStaffLive } from '../../composables/useStaffLive';
import { LATE_CANDIDATE_STATUSES, clockOffset, elapsedMinutes, lateLevel, newIds } from '../../operations';
import type { OperationsMeta, StationBoard, StationTicket } from '../../types';

/**
 * Écran d'un poste de préparation, KDS (cahier §7.4 ; R93 à R97, R102, R103).
 * Tablette d'abord : grandes cibles, notes en évidence, chronomètre, plein écran.
 */
const { t, locale } = useI18n();
const route = useRoute();
const { establishment } = useEstablishment();
const stationId = String(route.params.stationId);
const base = computed(() => `/establishments/${establishment.value?.id}`);

const board = ref<StationBoard['data'] | null>(null);
const meta = ref<OperationsMeta & { can_operate: boolean }>({
    server_time: '',
    late_warning_minutes: 10,
    late_alert_minutes: 20,
    can_operate: false,
});
const offset = ref(0);
const forbidden = ref(false);
const areaFilter = ref('');
const urgentOnly = ref(false);
const fullscreen = ref(false);
const root = ref<HTMLElement | null>(null);
const action = useSubmit();
const now = useNow();
const sound = useAlertSound(`sgdc.sound.kds.${stationId}`);
let known: Set<string> | null = null;

async function resync(): Promise<boolean> {
    try {
        const result = await apiFetch<StationBoard>(`${base.value}/kds/stations/${stationId}/tickets`);
        board.value = result.data;
        meta.value = result.meta;
        offset.value = clockOffset(result.meta.server_time);
        // R103 : un son pour chaque nouveau ticket à préparer (jamais au premier chargement).
        if (newIds(known, result.data.active).length > 0) sound.play();
        known = new Set(result.data.active.map((ticket) => ticket.id));
        return true;
    } catch (e) {
        if (e instanceof ApiError && (e.status === 403 || e.status === 404)) forbidden.value = true;
        return false;
    }
}

const live = useStaffLive({
    channel: () => (establishment.value ? `establishment.${establishment.value.id}.station.${stationId}` : null),
    resync,
});

async function act(ticket: StationTicket, path: string): Promise<void> {
    await action.run(() => apiFetch(`${base.value}/kds/tickets/${ticket.id}${path}`, { method: 'POST' }));
    // Succès comme refus (commande mise en attente entre-temps) : l'écran se resynchronise.
    await live.refresh();
}

const onFullscreenChange = () => (fullscreen.value = document.fullscreenElement !== null);
onMounted(() => document.addEventListener('fullscreenchange', onFullscreenChange));
onBeforeUnmount(() => {
    document.removeEventListener('fullscreenchange', onFullscreenChange);
    sound.dispose();
});

async function toggleFullscreen(): Promise<void> {
    if (document.fullscreenElement) await document.exitFullscreen();
    else await root.value?.requestFullscreen().catch(() => undefined);
}

const areas = computed(() => {
    const map = new Map<string, string>();
    for (const tk of [...(board.value?.active ?? []), ...(board.value?.recent ?? [])]) {
        if (tk.order.table) map.set(tk.order.table.area_id, tk.order.table.area);
    }
    return [...map.entries()].sort((a, b) => a[1].localeCompare(b[1]));
});

function visible(tk: StationTicket): boolean {
    if (areaFilter.value && tk.order.table?.area_id !== areaFilter.value) return false;
    if (urgentOnly.value && tk.order.priority !== 'urgent') return false;
    return true;
}

// L'ordre (urgentes puis plus anciennes) vient du serveur (R91).
const pending = computed(() => (board.value?.active ?? []).filter((tk) => tk.status === 'pending' && visible(tk)));
const preparing = computed(() =>
    (board.value?.active ?? []).filter((tk) => tk.status === 'in_preparation' && visible(tk)),
);
const recent = computed(() => (board.value?.recent ?? []).filter(visible));

const minutes = (tk: StationTicket) => elapsedMinutes(tk.order.submitted_at, now.value, offset.value);
const late = (tk: StationTicket) =>
    lateLevel(tk.order.late, minutes(tk), meta.value, LATE_CANDIDATE_STATUSES.includes(tk.order.status));
const onHold = (tk: StationTicket) => tk.order.status === 'on_hold';
</script>

<template>
    <div ref="root" class="space-y-4 bg-stone-100 p-1" :class="{ 'overflow-y-auto p-4': fullscreen }">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <RouterLink
                    v-if="!fullscreen"
                    :to="{ name: 'establishment.stations' }"
                    class="text-sm text-teal-800 underline"
                    >{{ t('pro.kds.back') }}</RouterLink
                >
                <h2 class="text-2xl font-bold" data-testid="kds-station">{{ board?.station.name }}</h2>
                <LiveBadge :state="live.state.value" :last-synced-at="live.lastSyncedAt.value" />
                <span v-if="!meta.can_operate && board" class="badge bg-stone-200 text-stone-800">{{
                    t('pro.kds.readOnly')
                }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-sm">
                <label class="flex min-h-11 items-center gap-2">
                    <input
                        type="checkbox"
                        class="size-5"
                        :checked="sound.enabled.value"
                        @change="sound.setEnabled(($event.target as HTMLInputElement).checked)"
                    />
                    {{ t('pro.kds.sound') }}
                </label>
                <span v-if="sound.enabled.value && !sound.unlocked.value" class="hint">{{
                    t('pro.board.soundLocked')
                }}</span>
                <select v-model="areaFilter" class="input w-auto" :aria-label="t('pro.board.area')">
                    <option value="">{{ t('pro.board.area') }} : {{ t('pro.board.all') }}</option>
                    <option v-for="[id, name] in areas" :key="id" :value="id">{{ name }}</option>
                </select>
                <label class="flex min-h-11 items-center gap-2">
                    <input v-model="urgentOnly" type="checkbox" class="size-5" />
                    {{ t('pro.kds.urgentOnly') }}
                </label>
                <button type="button" class="btn-secondary" data-testid="kds-fullscreen" @click="toggleFullscreen">
                    {{ fullscreen ? t('pro.kds.exitFullscreen') : t('pro.kds.fullscreen') }}
                </button>
            </div>
        </div>

        <p v-if="forbidden" class="alert-error" role="alert">{{ t('pro.kds.none') }}</p>
        <p v-if="action.message.value" class="alert-error" role="alert">{{ action.message.value }}</p>

        <div v-if="board" class="grid gap-4 lg:grid-cols-3">
            <section
                v-for="[key, tickets] in [
                    ['pending', pending],
                    ['in_preparation', preparing],
                    ['recent', recent],
                ] as const"
                :key="key"
                class="space-y-3"
                :data-testid="`kds-column-${key}`"
            >
                <h3 class="flex items-center justify-between text-base font-semibold text-stone-700">
                    {{ t(`pro.kds.columns.${key}`) }}
                    <span class="badge bg-stone-200 text-stone-800">{{ tickets.length }}</span>
                </h3>
                <p v-if="tickets.length === 0 && key !== 'recent'" class="text-stone-500">{{ t('pro.kds.empty') }}</p>

                <article
                    v-for="tk in tickets"
                    :key="tk.id"
                    :class="[
                        'card space-y-2 p-3',
                        late(tk) === 'alert' && key !== 'recent' ? 'ring-4 ring-red-600' : '',
                        late(tk) === 'warning' && key !== 'recent' ? 'ring-4 ring-amber-500' : '',
                        tk.status === 'cancelled' ? 'opacity-70' : '',
                    ]"
                    data-testid="kds-ticket"
                    :data-status="tk.status"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-3xl font-bold">{{ tk.order.number }}</span>
                        <span class="text-right">
                            <strong class="text-lg">{{ tk.order.table?.name }}</strong>
                            <span class="block text-sm text-stone-500">{{ tk.order.table?.area }}</span>
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1 text-sm">
                        <span class="font-semibold" data-testid="kds-timer">{{
                            t('pro.board.minutes', { n: minutes(tk) })
                        }}</span>
                        <span v-if="tk.order.priority === 'urgent'" class="badge bg-red-600 text-white">{{
                            t('pro.board.urgent')
                        }}</span>
                        <span v-if="late(tk) && key !== 'recent'" class="badge bg-red-100 text-red-900">{{
                            t(`pro.board.late.${late(tk)}`)
                        }}</span>
                        <span v-if="tk.order.is_test" class="badge bg-red-100 text-red-800">{{
                            t('pro.orders.test')
                        }}</span>
                    </div>
                    <p
                        v-if="onHold(tk)"
                        class="rounded bg-amber-100 p-2 font-semibold text-amber-900"
                        data-testid="kds-on-hold"
                    >
                        {{ t('pro.kds.onHold') }}
                    </p>
                    <p v-if="tk.status === 'cancelled'" class="rounded bg-red-100 p-2 font-semibold text-red-900">
                        {{ t('pro.kds.cancelled') }}
                    </p>
                    <p
                        v-for="issue in tk.issues"
                        :key="issue.id"
                        class="rounded bg-red-100 p-2 font-semibold text-red-900"
                        data-testid="kds-issue"
                    >
                        ⚠ {{ t('pro.service.openIssue', { kind: t(`pro.service.issueKinds.${issue.kind}`) }) }}
                        <template v-if="issue.item_name"> · {{ translated(issue.item_name, locale) }}</template>
                        <span v-if="issue.note" class="block font-normal">« {{ issue.note }} »</span>
                    </p>
                    <p v-if="tk.order.customer_note" class="rounded bg-amber-50 p-2 text-amber-900">
                        <strong>{{ t('pro.kds.orderNote') }} :</strong> {{ tk.order.customer_note }}
                    </p>

                    <ul class="divide-y divide-stone-200">
                        <li
                            v-for="item in tk.items"
                            :key="item.id"
                            class="flex items-start justify-between gap-2 py-2"
                            data-testid="kds-item"
                        >
                            <span :class="{ 'line-through opacity-60': item.status === 'cancelled' }">
                                <strong class="text-lg"
                                    >{{ item.quantity }} × {{ translated(item.name, locale) }}</strong
                                >
                                <span v-if="item.options.length" class="block text-stone-700">
                                    {{ item.options.map((o) => translated(o.name, locale)).join(', ') }}
                                </span>
                                <span v-if="item.note" class="block font-semibold text-amber-900"
                                    >« {{ item.note }} »</span
                                >
                            </span>
                            <button
                                v-if="
                                    meta.can_operate &&
                                    key !== 'recent' &&
                                    !onHold(tk) &&
                                    ['pending', 'in_preparation'].includes(item.status)
                                "
                                type="button"
                                class="btn-secondary shrink-0"
                                data-testid="item-ready"
                                :disabled="action.busy.value"
                                @click="act(tk, `/items/${item.id}/ready`)"
                            >
                                {{ t('pro.kds.lineReady') }}
                            </button>
                            <span v-else class="shrink-0 text-sm text-stone-600">{{
                                t(`client.itemStatus.${item.status}`)
                            }}</span>
                        </li>
                    </ul>

                    <div v-if="meta.can_operate && key !== 'recent' && !onHold(tk)" class="grid grid-cols-2 gap-2">
                        <button
                            v-if="tk.status === 'pending'"
                            type="button"
                            class="btn-secondary min-h-14 text-lg"
                            data-testid="ticket-start"
                            :disabled="action.busy.value"
                            @click="act(tk, '/start')"
                        >
                            {{ t('pro.kds.start') }}
                        </button>
                        <button
                            type="button"
                            :class="['btn-primary min-h-14 text-lg', tk.status === 'pending' ? '' : 'col-span-2']"
                            data-testid="ticket-ready"
                            :disabled="action.busy.value"
                            @click="act(tk, '/ready')"
                        >
                            {{ t('pro.kds.allReady') }}
                        </button>
                    </div>
                </article>
            </section>
        </div>
    </div>
</template>
