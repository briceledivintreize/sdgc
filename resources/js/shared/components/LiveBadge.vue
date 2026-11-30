<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { FALLBACK_REFRESH_MS, type LiveState } from '../realtime';

/**
 * Indicateur de connexion temps réel, toujours visible (cahier §7.4 ; R102) :
 * « En direct », « Reconnexion… », « Hors ligne — dernières données à HH:MM »,
 * ou l'actualisation périodique quand le temps réel n'est pas disponible.
 */
const props = defineProps<{ state: LiveState; lastSyncedAt: Date | null }>();
const { t, d } = useI18n();

const styles: Record<LiveState, string> = {
    live: 'bg-emerald-100 text-emerald-900 ring-emerald-600/30',
    reconnecting: 'bg-amber-100 text-amber-900 ring-amber-600/30',
    offline: 'bg-red-100 text-red-900 ring-red-600/30',
    polling: 'bg-stone-100 text-stone-800 ring-stone-500/30',
};
const dots: Record<LiveState, string> = {
    live: 'bg-emerald-600',
    reconnecting: 'bg-amber-600 animate-pulse',
    offline: 'bg-red-600',
    polling: 'bg-stone-500',
};

const label = computed(() =>
    props.state === 'polling' ? t('live.polling', { seconds: FALLBACK_REFRESH_MS / 1000 }) : t(`live.${props.state}`),
);
const lastSync = computed(() =>
    props.state !== 'live' && props.lastSyncedAt ? t('live.lastSync', { time: d(props.lastSyncedAt, 'time') }) : null,
);
</script>

<template>
    <div
        role="status"
        aria-live="polite"
        data-testid="live-status"
        :data-state="state"
        :class="[
            'inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm font-medium ring-1 ring-inset',
            styles[state],
        ]"
    >
        <span :class="['size-2 rounded-full', dots[state]]" aria-hidden="true"></span>
        <span>{{ label }}</span>
        <span v-if="lastSync" class="font-normal opacity-80">— {{ lastSync }}</span>
    </div>
</template>
