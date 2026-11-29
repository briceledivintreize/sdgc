<script setup lang="ts">
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
</script>

<template>
    <!-- Suivi de commande : Phase 4. -->
    <section class="my-auto rounded-2xl bg-white p-6 shadow-sm ring-1 ring-stone-200">
        <h1 class="text-2xl font-semibold">{{ t('client.tracking.title') }}</h1>
        <p class="mt-3 text-stone-600" data-testid="not-available">{{ t('client.tracking.notAvailable') }}</p>
    </section>
</template>
