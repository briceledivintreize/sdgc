<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { apiFetch } from '@shared/api';
import { useEstablishment } from '../composables/useEstablishment';
import { useStaffLive } from '../composables/useStaffLive';
import { useAuthStore } from '../stores/auth';
import type { InAppNotification } from '../types';

/**
 * Notifications personnelles (cahier §8.1 ; R124, R125). Elles ne sont jamais le seul
 * moyen de réception : chaque notification mène à l'écran qui fait foi.
 */
const { t, d } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const { establishment } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);

const items = ref<InAppNotification[]>([]);
const unread = ref(0);
const open = ref(false);

async function resync(): Promise<boolean> {
    try {
        const result = await apiFetch<{ data: InAppNotification[]; meta: { unread: number } }>(
            `${base.value}/notifications`,
        );
        items.value = result.data;
        unread.value = result.meta.unread;
        return true;
    } catch {
        return false;
    }
}

useStaffLive({
    channel: () => (auth.user ? `user.${auth.user.id}` : null),
    events: ['NotificationCreated'],
    resync,
});

function label(n: InAppNotification): string {
    const p = n.payload;
    if (n.type === 'service_request') {
        return t('pro.notifications.types.service_request', {
            table: p.table ?? '',
            request: t(`pro.service.requestTypes.${String(p.type)}`),
        });
    }
    if (n.type === 'stock_low') {
        return t('pro.notifications.types.stock_low', {
            name: String(p.name ?? ''),
            quantity: String(p.quantity ?? ''),
            unit: t(`pro.stocks.units.${String(p.unit)}`),
        });
    }
    return t(`pro.notifications.types.${n.type}`, { number: p.number ?? '' });
}

async function follow(n: InAppNotification): Promise<void> {
    open.value = false;
    if (!n.read_at) {
        await apiFetch(`${base.value}/notifications/${n.id}/read`, { method: 'POST' }).catch(() => undefined);
        void resync();
    }
    const targets: Record<string, string> = {
        order_issue: 'establishment.orders',
        customer_message: 'establishment.messages',
        stock_low: 'establishment.stocks',
    };
    const query =
        n.type === 'customer_message' && n.payload.conversation_id ? { c: String(n.payload.conversation_id) } : {};
    await router.push({
        name: targets[n.type] ?? 'establishment.service',
        params: { id: establishment.value?.id },
        query,
    });
}

async function markAll(): Promise<void> {
    await apiFetch(`${base.value}/notifications/read-all`, { method: 'POST' }).catch(() => undefined);
    await resync();
}
</script>

<template>
    <div class="relative">
        <button
            type="button"
            class="btn-secondary relative"
            :aria-expanded="open"
            :aria-label="t('pro.notifications.open', { n: unread })"
            data-testid="notifications-bell"
            @click="open = !open"
        >
            🔔
            <span
                v-if="unread > 0"
                class="absolute -top-1 -right-1 min-w-5 rounded-full bg-red-600 px-1 text-xs font-bold text-white"
                data-testid="notifications-unread"
                >{{ unread }}</span
            >
        </button>
        <div
            v-if="open"
            class="absolute right-0 z-20 mt-2 w-80 max-w-[90vw] rounded-lg bg-white p-2 shadow-lg ring-1 ring-stone-200"
            data-testid="notifications-panel"
        >
            <div class="flex items-center justify-between px-2 py-1">
                <strong>{{ t('pro.notifications.title') }}</strong>
                <button v-if="unread > 0" type="button" class="text-sm text-teal-800 underline" @click="markAll">
                    {{ t('pro.notifications.markAll') }}
                </button>
            </div>
            <p v-if="items.length === 0" class="px-2 py-3 text-sm text-stone-500">{{ t('pro.notifications.empty') }}</p>
            <ul class="max-h-96 overflow-y-auto">
                <li v-for="n in items" :key="n.id">
                    <button
                        type="button"
                        :class="[
                            'w-full rounded px-2 py-2 text-left text-sm hover:bg-stone-50',
                            n.read_at ? 'text-stone-500' : 'font-medium',
                        ]"
                        data-testid="notification-item"
                        @click="follow(n)"
                    >
                        {{ label(n) }}
                        <span class="block text-xs text-stone-500">{{ d(new Date(n.created_at), 'short') }}</span>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
