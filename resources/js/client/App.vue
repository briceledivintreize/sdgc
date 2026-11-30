<script setup lang="ts">
import ConnectionBadge from '@shared/components/ConnectionBadge.vue';
import OfflineNotice from './components/OfflineNotice.vue';
</script>

<template>
    <div class="mx-auto flex min-h-dvh max-w-lg flex-col px-4 py-4">
        <header class="flex justify-end">
            <ConnectionBadge />
        </header>
        <OfflineNotice />
        <main class="flex flex-1 flex-col">
            <RouterView />
        </main>
    </div>
</template>
