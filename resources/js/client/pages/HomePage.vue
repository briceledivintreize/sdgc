<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { recentOrders, type RecentOrder } from '../recentOrders';

/**
 * Accueil de l'application client installée (docs/12-pwa-reseau.md R146, R150) : on
 * commande en scannant le QR Code de la table ; les commandes récentes de cet appareil
 * restent accessibles.
 */
const { t, d } = useI18n();
const orders = ref<RecentOrder[]>([]);

onMounted(() => {
    orders.value = recentOrders();
});
</script>

<template>
    <section class="flex flex-1 flex-col gap-4 py-6">
        <div class="rounded-2xl bg-white p-6 text-center shadow-sm ring-1 ring-stone-200">
            <h1 class="text-xl font-semibold">{{ t('client.home.title') }}</h1>
            <p class="mt-2 text-stone-600" data-testid="home-scan">{{ t('client.home.scan') }}</p>
        </div>

        <div v-if="orders.length" class="rounded-2xl bg-white p-4 ring-1 ring-stone-200">
            <h2 class="font-semibold">{{ t('client.home.recent') }}</h2>
            <ul class="mt-2 divide-y divide-stone-100" data-testid="home-orders">
                <li v-for="o in orders" :key="o.trackingToken">
                    <RouterLink
                        :to="{ name: 'tracking', params: { trackingToken: o.trackingToken } }"
                        class="flex min-h-11 items-center justify-between py-2"
                    >
                        <span>
                            <strong>{{ o.number }}</strong> · {{ o.establishment }}
                            <span class="block text-xs text-stone-500">{{ d(new Date(o.at), 'short') }}</span>
                        </span>
                        <span class="text-sm font-semibold text-teal-800">{{ t('client.myOrders.follow') }} →</span>
                    </RouterLink>
                </li>
            </ul>
        </div>
    </section>
</template>
