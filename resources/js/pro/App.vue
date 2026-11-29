<script setup lang="ts">
import ConnectionBadge from '@shared/components/ConnectionBadge.vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
</script>

<template>
    <div class="flex min-h-dvh flex-col">
        <header class="flex items-center justify-between gap-4 border-b border-stone-200 bg-white px-6 py-3">
            <span class="text-lg font-semibold">{{ t('pro.title') }}</span>
            <ConnectionBadge />
        </header>
        <main class="flex-1 p-6">
            <RouterView />
        </main>
    </div>
</template>
