<script setup lang="ts">
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
</script>

<template>
    <!-- Authentification et gestion : Phase 1. Rien n'est simulé ici (cahier §0.1 r.8). -->
    <section class="max-w-2xl rounded-xl bg-white p-6 shadow-sm ring-1 ring-stone-200">
        <h1 class="text-xl font-semibold">{{ t('pro.foundations') }}</h1>
        <p class="mt-2 text-stone-600" data-testid="not-available">{{ t('pro.notAvailable') }}</p>
    </section>
</template>
