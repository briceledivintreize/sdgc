<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { QrCode, ServiceTable, TableStatus } from '../types';

/**
 * Carte d'une table : statut, sessions ouvertes, QR Code. Les boutons ne sont
 * affichés que si l'utilisateur a la permission ; le serveur fait autorité (§17).
 */
const props = defineProps<{
    table: ServiceTable;
    qrCodes: QrCode[];
    can: (permission: string) => boolean;
    allowShared: boolean;
    imageBase: string;
    busy: boolean;
}>();

const emit = defineEmits<{
    open: [guestCount: number | null];
    close: [sessionId: string];
    status: [status: TableStatus];
    generateQr: [kind: 'production' | 'test'];
    revokeQr: [qrCodeId: string];
}>();

const { t, d } = useI18n();
const guests = ref<number | null>(null);

const production = computed(() => props.qrCodes.find((q) => q.kind === 'production') ?? null);
const testQr = computed(() => props.qrCodes.find((q) => q.kind === 'test') ?? null);
const hasSession = computed(() => props.table.open_sessions.length > 0);
const canOpen = computed(() => props.table.status !== 'out_of_service' && (!hasSession.value || props.allowShared));
const manualStatuses: TableStatus[] = ['available', 'reserved', 'cleaning'];

const statusStyle: Record<TableStatus, string> = {
    available: 'bg-emerald-100 text-emerald-900',
    occupied: 'bg-amber-100 text-amber-900',
    reserved: 'bg-sky-100 text-sky-900',
    cleaning: 'bg-violet-100 text-violet-900',
    out_of_service: 'bg-stone-200 text-stone-700',
};

function confirmThen(message: string, action: () => void): void {
    if (window.confirm(message)) action();
}
</script>

<template>
    <article class="card flex flex-col gap-3" :data-testid="`table-${table.display_name}`">
        <header class="flex items-start justify-between gap-2">
            <div>
                <h3 class="text-lg font-semibold">
                    {{ t(`pro.floor.types.${table.table_type}`) }} {{ table.display_name }}
                </h3>
                <p class="text-sm text-stone-600">{{ t('pro.floor.seats', { n: table.capacity }, table.capacity) }}</p>
            </div>
            <span :class="['badge', statusStyle[table.status]]" data-testid="table-status">
                {{ t(`pro.floor.statuses.${table.status}`) }}
            </span>
        </header>

        <!-- Sessions ouvertes -->
        <ul v-if="hasSession" class="space-y-2">
            <li
                v-for="s in table.open_sessions"
                :key="s.id"
                class="flex flex-wrap items-center justify-between gap-2 text-sm"
            >
                <span>
                    {{ t('pro.floor.openedAt', { time: d(new Date(s.opened_at), 'time') }) }}
                    <template v-if="s.guest_count">
                        · {{ t('pro.floor.guests', { n: s.guest_count }, s.guest_count) }}</template
                    >
                    <template v-if="s.responsible?.name"> · {{ s.responsible.name }}</template>
                </span>
                <button
                    v-if="can('tables.operate')"
                    type="button"
                    class="btn-secondary"
                    :disabled="busy"
                    @click="
                        confirmThen(t('pro.floor.confirmClose', { name: table.display_name }), () =>
                            emit('close', s.id),
                        )
                    "
                >
                    {{ t('pro.floor.close') }}
                </button>
            </li>
        </ul>

        <!-- Ouvrir la table -->
        <form
            v-if="can('tables.operate') && canOpen"
            class="flex items-end gap-2"
            @submit.prevent="emit('open', guests)"
        >
            <label class="flex-1">
                <span class="label"
                    >{{ t('pro.floor.guestCount') }}
                    <span class="font-normal text-stone-500">({{ t('common.optional') }})</span></span
                >
                <input v-model.number="guests" type="number" min="1" max="500" class="input" inputmode="numeric" />
            </label>
            <button type="submit" class="btn-primary" :disabled="busy">{{ t('pro.floor.open') }}</button>
        </form>

        <!-- Statut manuel (R24 à R26) -->
        <div v-if="!hasSession" class="flex flex-wrap gap-2">
            <template v-if="can('tables.operate') && table.status !== 'out_of_service'">
                <button
                    v-for="s in manualStatuses.filter((x) => x !== table.status)"
                    :key="s"
                    type="button"
                    class="btn-secondary"
                    :disabled="busy"
                    @click="emit('status', s)"
                >
                    {{ t(`pro.floor.statuses.${s}`) }}
                </button>
            </template>
            <template v-if="can('floor.manage')">
                <button
                    v-if="table.status !== 'out_of_service'"
                    type="button"
                    class="btn-danger"
                    :disabled="busy"
                    @click="emit('status', 'out_of_service')"
                >
                    {{ t('pro.floor.outOfService') }}
                </button>
                <button
                    v-else
                    type="button"
                    class="btn-secondary"
                    :disabled="busy"
                    @click="emit('status', 'available')"
                >
                    {{ t('pro.floor.backInService') }}
                </button>
            </template>
        </div>

        <!-- QR Codes (§5.4) -->
        <footer v-if="can('qr.manage')" class="space-y-2 border-t border-stone-200 pt-3">
            <div v-if="production" class="flex flex-wrap items-center gap-2 text-sm" data-testid="qr-production">
                <span class="badge">QR {{ t('pro.floor.qr.version', { n: production.version }) }}</span>
                <span class="text-stone-600">{{
                    production.printed_at ? t('pro.floor.qr.printed') : t('pro.floor.qr.notPrinted')
                }}</span>
                <a
                    :href="production.url ?? '#'"
                    target="_blank"
                    rel="noopener"
                    class="btn-secondary"
                    data-testid="qr-test-link"
                    >{{ t('pro.floor.qr.test') }}</a
                >
                <a :href="`${imageBase}/${production.id}/image?format=svg&download=1`" class="btn-secondary">SVG</a>
                <a :href="`${imageBase}/${production.id}/image?format=png&download=1`" class="btn-secondary">PNG</a>
                <button
                    type="button"
                    class="btn-secondary"
                    :disabled="busy"
                    @click="confirmThen(t('pro.floor.qr.confirmRegenerate'), () => emit('generateQr', 'production'))"
                >
                    {{ t('pro.floor.qr.regenerate') }}
                </button>
                <button
                    type="button"
                    class="btn-danger"
                    :disabled="busy"
                    @click="confirmThen(t('pro.floor.qr.confirmRevoke'), () => emit('revokeQr', production!.id))"
                >
                    {{ t('pro.floor.qr.revoke') }}
                </button>
            </div>
            <button v-else type="button" class="btn-primary" :disabled="busy" @click="emit('generateQr', 'production')">
                {{ t('pro.floor.qr.generate') }}
            </button>

            <div class="flex flex-wrap items-center gap-2 text-sm">
                <template v-if="testQr">
                    <span class="badge bg-red-100 text-red-800">{{ t('pro.floor.qr.testBadge') }}</span>
                    <a :href="testQr.url ?? '#'" target="_blank" rel="noopener" class="text-teal-800 underline">{{
                        t('pro.floor.qr.test')
                    }}</a>
                    <button
                        type="button"
                        class="text-red-700 underline"
                        :disabled="busy"
                        @click="emit('revokeQr', testQr!.id)"
                    >
                        {{ t('pro.floor.qr.revoke') }}
                    </button>
                </template>
                <button
                    v-else
                    type="button"
                    class="text-teal-800 underline"
                    :disabled="busy"
                    @click="emit('generateQr', 'test')"
                >
                    + {{ t('pro.floor.qr.generateTest') }}
                </button>
            </div>
        </footer>
    </article>
</template>
