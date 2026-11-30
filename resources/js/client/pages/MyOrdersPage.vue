<script setup lang="ts">
import ServiceButtons from '../components/ServiceButtons.vue';
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { ApiError, apiFetch, NetworkError } from '@shared/api';
import { formatApiMoney } from '@shared/money';
import type { CustomerOrder } from '../types';

/** « Mes commandes » : celles de la session client de ce téléphone (R83). */
const { t, d, locale } = useI18n();
const route = useRoute();
const token = String(route.params.token);
const orders = ref<CustomerOrder[] | null>(null);
const error = ref<'session' | 'network' | 'unexpected' | null>(null);

async function load(): Promise<void> {
    error.value = null;
    try {
        orders.value = (await apiFetch<{ data: CustomerOrder[] }>('/public/my-orders')).data;
    } catch (e) {
        if (e instanceof ApiError && e.code === 'customer_session_required') error.value = 'session';
        else error.value = e instanceof NetworkError ? 'network' : 'unexpected';
    }
}

onMounted(load);
</script>

<template>
    <section class="flex flex-1 flex-col">
        <RouterLink :to="{ name: 'menu', params: { token } }" class="text-sm text-teal-800 underline"
            >← {{ t('client.menu.title') }}</RouterLink
        >
        <h1 class="mt-2 text-2xl font-bold">{{ t('client.myOrders.title') }}</h1>

        <p v-if="error" class="mt-4 rounded-xl bg-amber-50 p-4 text-amber-900" role="alert">
            {{
                error === 'session'
                    ? t('client.menu.sessionExpired')
                    : t(error === 'network' ? 'client.qr.network' : 'errors.unexpected')
            }}
        </p>
        <p v-else-if="!orders" class="mt-6 text-center text-stone-600" role="status">{{ t('common.loading') }}</p>
        <p v-else-if="orders.length === 0" class="mt-6 text-center text-stone-600">{{ t('client.myOrders.empty') }}</p>

        <ul v-else class="mt-4 space-y-3" data-testid="my-orders">
            <li v-for="o in orders" :key="o.tracking_token">
                <RouterLink
                    :to="{ name: 'tracking', params: { trackingToken: o.tracking_token } }"
                    class="flex items-center justify-between gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200"
                >
                    <span>
                        <span class="text-2xl font-bold">{{ o.number }}</span>
                        <span class="ml-2 text-sm text-stone-500">{{ d(new Date(o.submitted_at), 'time') }}</span>
                        <span class="block text-sm"
                            >{{ t(`client.status.${o.status}`) }} · {{ formatApiMoney(o.total, locale) }}</span
                        >
                    </span>
                    <span class="text-sm font-semibold text-teal-800">{{ t('client.myOrders.follow') }} →</span>
                </RouterLink>
            </li>
        </ul>
        <ServiceButtons />
    </section>
</template>
