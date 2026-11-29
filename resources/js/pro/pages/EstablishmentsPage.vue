<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import { useSubmit } from '../composables/useSubmit';
import type { EstablishmentSummary } from '../types';

const { t } = useI18n();
const { busy, message, run } = useSubmit();
const establishments = ref<EstablishmentSummary[]>([]);
const loaded = ref(false);

onMounted(async () => {
    const result = await run(() => apiFetch<{ data: EstablishmentSummary[] }>('/establishments'));
    if (result) establishments.value = result.data;
    loaded.value = true;
});
</script>

<template>
    <section>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ t('pro.establishments.title') }}</h1>
            <RouterLink :to="{ name: 'establishments.create' }" class="btn-primary">{{
                t('pro.establishments.create')
            }}</RouterLink>
        </div>

        <p v-if="busy">{{ t('common.loading') }}</p>
        <p v-else-if="message" class="alert-error" role="alert">{{ message }}</p>
        <div
            v-else-if="loaded && establishments.length === 0"
            class="card space-y-2 text-stone-700"
            data-testid="empty-establishments"
        >
            <p>{{ t('pro.establishments.empty') }}</p>
            <p class="text-sm text-stone-500">{{ t('pro.establishments.emptyStaff') }}</p>
        </div>

        <ul v-else class="grid gap-4 sm:grid-cols-2">
            <li v-for="e in establishments" :key="e.id">
                <RouterLink
                    :to="`/etablissements/${e.id}`"
                    class="card block hover:ring-teal-700"
                    data-testid="establishment-card"
                >
                    <span class="block text-lg font-semibold">{{ e.name }}</span>
                    <span class="mt-1 block text-sm text-stone-600"
                        >{{ t(`pro.types.${e.type}`) }} · {{ e.organization.name }}</span
                    >
                </RouterLink>
            </li>
        </ul>
    </section>
</template>
