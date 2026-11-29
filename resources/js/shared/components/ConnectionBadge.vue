<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useConnectionStatus } from '../connection';

const { t, d } = useI18n();
const { state, lastContactAt } = useConnectionStatus();

const styles = {
    online: 'bg-emerald-100 text-emerald-900 ring-emerald-600/30',
    degraded: 'bg-amber-100 text-amber-900 ring-amber-600/30',
    offline: 'bg-red-100 text-red-900 ring-red-600/30',
} as const;

const dots = {
    online: 'bg-emerald-600',
    degraded: 'bg-amber-600',
    offline: 'bg-red-600',
} as const;

const lastContact = computed(() =>
    lastContactAt.value ? t('connection.lastContact', { time: d(lastContactAt.value, 'time') }) : null,
);
</script>

<template>
    <div
        role="status"
        aria-live="polite"
        :data-state="state"
        :class="[
            'inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm font-medium ring-1 ring-inset',
            styles[state],
        ]"
    >
        <span :class="['size-2 rounded-full', dots[state]]" aria-hidden="true"></span>
        <span>{{ t(`connection.${state}`) }}</span>
        <span v-if="state !== 'online' && lastContact" class="font-normal opacity-80">· {{ lastContact }}</span>
    </div>
</template>
