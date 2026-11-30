<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { apiFetch } from '@shared/api';
import NotificationBell from '../../components/NotificationBell.vue';
import { provideEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { Establishment } from '../../types';

const { t } = useI18n();
const route = useRoute();
const { busy, message, run } = useSubmit();
const establishment = ref<Establishment | null>(null);

async function reload(): Promise<void> {
    const result = await run(() => apiFetch<{ data: Establishment }>(`/establishments/${String(route.params.id)}`));
    establishment.value = result?.data ?? null;
}

const can = (permission: string): boolean => establishment.value?.my_permissions.includes(permission) ?? false;
provideEstablishment({ establishment, can, reload });

watch(() => route.params.id, reload, { immediate: true });

const tabs = computed(() =>
    [
        { name: 'establishment.overview', label: t('pro.nav.overview'), permission: 'establishment.view' },
        { name: 'establishment.orders', label: t('pro.nav.orders'), permission: 'orders.view' },
        { name: 'establishment.service', label: t('pro.nav.service'), permission: 'floor.view' },
        { name: 'establishment.messages', label: t('pro.nav.messages'), permission: 'messages.handle' },
        { name: 'establishment.stations', label: t('pro.nav.stations'), permission: 'orders.view' },
        { name: 'establishment.cashier', label: t('pro.nav.cashier'), permission: 'billing.view' },
        { name: 'establishment.reports', label: t('pro.nav.reports'), permission: 'reports.view' },
        { name: 'establishment.stocks', label: t('pro.nav.stocks'), permission: 'inventory.view' },
        { name: 'establishment.floor', label: t('pro.nav.floor'), permission: 'floor.view' },
        { name: 'establishment.menu', label: t('pro.nav.menu'), permission: 'catalog.view' },
        { name: 'establishment.team', label: t('pro.nav.team'), permission: 'team.view' },
        { name: 'establishment.roles', label: t('pro.nav.roles'), permission: 'team.view' },
        { name: 'establishment.audit', label: t('pro.nav.audit'), permission: 'audit.view' },
    ].filter((tab) => can(tab.permission)),
);
</script>

<template>
    <section>
        <p v-if="busy && !establishment">{{ t('common.loading') }}</p>
        <p v-else-if="message" class="alert-error" role="alert">{{ message }}</p>

        <template v-if="establishment">
            <RouterLink to="/" class="text-sm text-teal-800 underline"
                >← {{ t('pro.establishments.title') }}</RouterLink
            >
            <div class="mt-2 flex items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold" data-testid="establishment-name">{{ establishment.name }}</h1>
                <NotificationBell :key="establishment.id" />
            </div>

            <nav
                class="mt-4 mb-6 flex gap-1 overflow-x-auto border-b border-stone-200"
                :aria-label="establishment.name"
            >
                <RouterLink
                    v-for="tab in tabs"
                    :key="tab.name"
                    :to="{ name: tab.name, params: { id: establishment.id } }"
                    class="min-h-11 border-b-2 border-transparent px-3 py-3 text-sm font-medium whitespace-nowrap text-stone-600 hover:text-stone-900"
                    exact-active-class="!border-teal-700 !text-teal-800"
                >
                    {{ tab.label }}
                </RouterLink>
            </nav>

            <RouterView />
        </template>
    </section>
</template>
