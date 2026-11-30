<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { API_BASE, ApiError, apiFetch } from '@shared/api';
import { formatApiMoney, type ApiMoney } from '@shared/money';
import FormField from '../../components/FormField.vue';
import TableCard from '../../components/TableCard.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { Area, EstablishmentSettings, QrCode, ServiceTable, TableStatus, TableType } from '../../types';

const { t, locale } = useI18n();
const { establishment, can } = useEstablishment();
const loader = useSubmit();
const acting = useSubmit();
const areaForm = useSubmit();
const tableForm = useSubmit();

const base = computed(() => `/establishments/${establishment.value?.id}`);
const imageBase = computed(() => `${API_BASE}${base.value}/qr-codes`);

const areas = ref<Area[]>([]);
const tables = ref<ServiceTable[]>([]);
const qrCodes = ref<QrCode[]>([]);
const settings = ref<EstablishmentSettings | null>(null);
const notice = ref<string | null>(null);

const newAreaName = ref('');
const newTable = ref<Record<string, { display_name: string; table_type: TableType; capacity: number }>>({});
const tableTypes: TableType[] = ['table', 'counter', 'booth', 'seat', 'cabin', 'private_room'];

const unprintedIds = computed(() =>
    qrCodes.value.filter((q) => q.kind === 'production' && !q.printed_at).map((q) => q.id),
);

async function load(): Promise<void> {
    await loader.run(async () => {
        const [a, tb, s, q] = await Promise.all([
            apiFetch<{ data: Area[] }>(`${base.value}/areas`),
            apiFetch<{ data: ServiceTable[] }>(`${base.value}/tables`),
            apiFetch<{ data: EstablishmentSettings }>(`${base.value}/settings`),
            can('qr.manage') ? apiFetch<{ data: QrCode[] }>(`${base.value}/qr-codes`) : Promise.resolve({ data: [] }),
        ]);
        areas.value = a.data;
        tables.value = tb.data;
        settings.value = s.data;
        qrCodes.value = q.data;
        for (const area of a.data) newTable.value[area.id] ??= { display_name: '', table_type: 'table', capacity: 4 };
    });
}

onMounted(load);

/** Exécute une action puis recharge, en laissant l'erreur serveur affichée telle quelle. */
async function act(action: () => Promise<unknown>): Promise<void> {
    notice.value = null;
    await acting.run(action);
    await load();
}

async function addArea(): Promise<void> {
    await areaForm.run(() => apiFetch(`${base.value}/areas`, { method: 'POST', body: { name: newAreaName.value } }));
    if (!areaForm.message.value && Object.keys(areaForm.fieldErrors.value).length === 0) {
        newAreaName.value = '';
        await load();
    }
}

async function addTable(areaId: string): Promise<void> {
    const form = newTable.value[areaId];
    if (!form) return;
    await tableForm.run(() => apiFetch(`${base.value}/tables`, { method: 'POST', body: { area_id: areaId, ...form } }));
    if (!tableForm.message.value && Object.keys(tableForm.fieldErrors.value).length === 0) {
        newTable.value[areaId] = { display_name: '', table_type: form.table_type, capacity: form.capacity };
        await load();
    }
}

const removeArea = (id: string) => act(() => apiFetch(`${base.value}/areas/${id}`, { method: 'DELETE' }));
const openTable = (id: string, guestCount: number | null) =>
    act(() =>
        apiFetch(`${base.value}/tables/${id}/sessions`, { method: 'POST', body: { guest_count: guestCount || null } }),
    );
async function closeSession(sessionId: string): Promise<void> {
    const path = `${base.value}/table-sessions/${sessionId}/close`;
    await act(async () => {
        try {
            await apiFetch(path, { method: 'POST' });
        } catch (e) {
            // R143 : solde restant ; avec payments.correct, on peut le laisser avec un motif.
            if (!(e instanceof ApiError && e.code === 'session_has_unpaid_balance' && can('payments.correct'))) throw e;
            const unpaid = e.problem.context?.unpaid as ApiMoney | undefined;
            const reason = window.prompt(
                t('pro.floor.leaveBalancePrompt', { amount: unpaid ? formatApiMoney(unpaid, locale.value) : '' }),
            );
            if (!reason || reason.trim().length < 3) throw e;
            await apiFetch(path, { method: 'POST', body: { leave_balance_reason: reason.trim() } });
        }
    });
}
const setStatus = (id: string, status: TableStatus) =>
    act(() => apiFetch(`${base.value}/tables/${id}/status`, { method: 'PUT', body: { status } }));
const generateQr = (id: string, kind: 'production' | 'test') =>
    act(() => apiFetch(`${base.value}/tables/${id}/qr-codes`, { method: 'POST', body: { kind } }));
const revokeQr = (qrId: string) => act(() => apiFetch(`${base.value}/qr-codes/${qrId}`, { method: 'DELETE' }));

async function saveSettings(patch: Partial<EstablishmentSettings['tables']>): Promise<void> {
    await act(() => apiFetch(`${base.value}/settings`, { method: 'PATCH', body: { tables: patch } }));
}

async function markPrinted(): Promise<void> {
    const result = await acting.run(() =>
        apiFetch<{ data: { marked: number } }>(`${base.value}/qr-codes/printed`, {
            method: 'POST',
            body: { qr_code_ids: unprintedIds.value },
        }),
    );
    await load();
    if (result) notice.value = t('pro.floor.qr.markedPrinted', { n: result.data.marked });
}

const tablesOf = (areaId: string) => tables.value.filter((x) => x.area_id === areaId);
const qrOf = (tableId: string) => qrCodes.value.filter((q) => q.table_id === tableId);
</script>

<template>
    <div class="space-y-6">
        <p v-if="loader.message.value" class="alert-error" role="alert">{{ loader.message.value }}</p>
        <p v-if="acting.message.value" class="alert-error" role="alert" data-testid="floor-error">
            {{ acting.message.value }}
        </p>
        <p v-if="notice" class="alert-success" role="status">{{ notice }}</p>

        <!-- Impression des QR (§5.4) -->
        <section v-if="can('qr.manage') && qrCodes.length > 0" class="card flex flex-wrap items-center gap-3">
            <a :href="`${imageBase}/sheet?kind=production`" class="btn-primary" data-testid="qr-sheet">{{
                t('pro.floor.qr.sheet')
            }}</a>
            <a
                v-if="qrCodes.some((q) => q.kind === 'test')"
                :href="`${imageBase}/sheet?kind=test`"
                class="btn-secondary"
                >{{ t('pro.floor.qr.sheetTest') }}</a
            >
            <button
                v-if="unprintedIds.length > 0"
                type="button"
                class="btn-secondary"
                :disabled="acting.busy.value"
                @click="markPrinted"
            >
                {{ t('pro.floor.qr.markPrinted') }} ({{ unprintedIds.length }})
            </button>
        </section>

        <p v-if="!loader.busy.value && areas.length === 0" class="card text-stone-700" data-testid="floor-empty">
            {{ t('pro.floor.empty') }}
        </p>

        <!-- Zones et tables -->
        <section v-for="area in areas" :key="area.id" class="space-y-3" :data-testid="`area-${area.name}`">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xl font-semibold">{{ area.name }}</h2>
                <button
                    v-if="can('floor.manage') && tablesOf(area.id).length === 0"
                    type="button"
                    class="text-sm text-red-700 underline"
                    @click="removeArea(area.id)"
                >
                    {{ t('pro.floor.deleteArea') }}
                </button>
            </div>

            <p v-if="tablesOf(area.id).length === 0" class="text-sm text-stone-600">{{ t('pro.floor.noTables') }}</p>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <TableCard
                    v-for="tb in tablesOf(area.id)"
                    :key="tb.id"
                    :table="tb"
                    :qr-codes="qrOf(tb.id)"
                    :can="can"
                    :allow-shared="settings?.tables.allow_shared_sessions ?? false"
                    :image-base="imageBase"
                    :busy="acting.busy.value"
                    @open="(g) => openTable(tb.id, g)"
                    @close="closeSession"
                    @status="(s) => setStatus(tb.id, s)"
                    @generate-qr="(k) => generateQr(tb.id, k)"
                    @revoke-qr="revokeQr"
                />
            </div>

            <form
                v-if="can('floor.manage') && newTable[area.id]"
                class="card grid gap-3 sm:grid-cols-[1fr_12rem_7rem_auto] sm:items-end"
                novalidate
                @submit.prevent="addTable(area.id)"
            >
                <FormField v-slot="f" :label="t('pro.floor.tableName')" :error="tableForm.errorFor('display_name')">
                    <input
                        :id="f.id"
                        v-model="newTable[area.id]!.display_name"
                        class="input"
                        required
                        :aria-invalid="f.invalid"
                    />
                </FormField>
                <FormField v-slot="f" :label="t('pro.floor.tableType')">
                    <select :id="f.id" v-model="newTable[area.id]!.table_type" class="input">
                        <option v-for="ty in tableTypes" :key="ty" :value="ty">{{ t(`pro.floor.types.${ty}`) }}</option>
                    </select>
                </FormField>
                <FormField v-slot="f" :label="t('pro.floor.capacity')" :error="tableForm.errorFor('capacity')">
                    <input
                        :id="f.id"
                        v-model.number="newTable[area.id]!.capacity"
                        type="number"
                        min="1"
                        max="100"
                        class="input"
                        inputmode="numeric"
                    />
                </FormField>
                <button type="submit" class="btn-primary" :disabled="tableForm.busy.value">
                    {{ t('pro.floor.addTable') }}
                </button>
                <p v-if="tableForm.message.value" class="alert-error sm:col-span-4" role="alert">
                    {{ tableForm.message.value }}
                </p>
            </form>
        </section>

        <!-- Nouvelle zone -->
        <form
            v-if="can('floor.manage')"
            class="card flex flex-wrap items-end gap-3"
            novalidate
            @submit.prevent="addArea"
        >
            <FormField
                v-slot="f"
                :label="t('pro.floor.areaName')"
                :error="areaForm.errorFor('name')"
                class="min-w-56 flex-1"
            >
                <input :id="f.id" v-model="newAreaName" class="input" required :aria-invalid="f.invalid" />
            </FormField>
            <button type="submit" class="btn-secondary" :disabled="areaForm.busy.value">
                {{ t('pro.floor.addArea') }}
            </button>
            <p v-if="areaForm.message.value" class="alert-error w-full" role="alert">{{ areaForm.message.value }}</p>
        </form>

        <!-- Règles de service (§19) -->
        <section v-if="can('floor.manage') && settings" class="card space-y-3">
            <h2 class="text-lg font-semibold">{{ t('pro.floor.settingsTitle') }}</h2>
            <label class="flex min-h-11 items-center gap-3">
                <input
                    type="checkbox"
                    class="size-5"
                    :checked="settings.tables.allow_shared_sessions"
                    @change="saveSettings({ allow_shared_sessions: ($event.target as HTMLInputElement).checked })"
                />
                {{ t('pro.floor.allowShared') }}
            </label>
            <label class="flex flex-wrap items-center gap-3">
                {{ t('pro.floor.statusAfterClose') }}
                <select
                    class="input w-auto"
                    :value="settings.tables.status_after_close"
                    @change="
                        saveSettings({
                            status_after_close: ($event.target as HTMLSelectElement).value as 'available' | 'cleaning',
                        })
                    "
                >
                    <option value="available">{{ t('pro.floor.statuses.available') }}</option>
                    <option value="cleaning">{{ t('pro.floor.statuses.cleaning') }}</option>
                </select>
            </label>
        </section>
    </div>
</template>
