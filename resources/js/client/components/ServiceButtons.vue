<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, NetworkError, apiFetch } from '@shared/api';
import { useLiveChannel } from '@shared/realtime';
import { authorizeCustomerChannel } from '../realtime';

/**
 * Appeler un serveur, demander l'addition (décision D5 ; cahier §4.2 points 11 et 13 ;
 * R119 à R122). La table vient de la session client, jamais du navigateur.
 * Demander l'addition ne déclenche aucun paiement : c'est dit au client.
 */
type RequestType = 'call_waiter' | 'bill';

interface CustomerRequest {
    id: string;
    type: RequestType;
    status: 'open' | 'acknowledged' | 'resolved' | 'cancelled';
}

const { t } = useI18n();
const requests = ref<CustomerRequest[]>([]);
const enabled = ref<Record<RequestType, boolean>>({ call_waiter: false, bill: false });
const channel = ref<string | null>(null);
const available = ref(false);
const composing = ref<RequestType | null>(null);
const note = ref('');
const busy = ref(false);
const message = ref<string | null>(null);

async function resync(): Promise<boolean> {
    try {
        const result = await apiFetch<{
            data: CustomerRequest[];
            meta: { call_waiter_enabled: boolean; bill_request_enabled: boolean; realtime_channel: string };
        }>('/public/service-requests');
        requests.value = result.data;
        enabled.value = { call_waiter: result.meta.call_waiter_enabled, bill: result.meta.bill_request_enabled };
        channel.value = result.meta.realtime_channel;
        available.value = true;
        return true;
    } catch (e) {
        // Sans session client (lien de suivi ouvert ailleurs) : les boutons ne s'affichent pas.
        if (e instanceof ApiError && e.status === 401) available.value = false;
        return false;
    }
}

useLiveChannel({
    channel: () => channel.value,
    events: ['ServiceRequestUpdated'],
    authorize: authorizeCustomerChannel,
    resync,
});

const pending = computed(() => requests.value.filter((r) => r.status === 'open' || r.status === 'acknowledged'));
const pendingOf = (type: RequestType) => pending.value.find((r) => r.type === type) ?? null;

async function submit(): Promise<void> {
    if (!composing.value) return;
    busy.value = true;
    message.value = null;
    try {
        await apiFetch<{ data: CustomerRequest }>('/public/service-requests', {
            method: 'POST',
            body: { type: composing.value, note: note.value.trim() || null },
        });
        composing.value = null;
        note.value = '';
        await resync();
    } catch (e) {
        // Rien n'a été transmis si le serveur est injoignable : on le dit (cahier §0.1 r.8).
        message.value =
            e instanceof NetworkError
                ? t('errors.network')
                : e instanceof ApiError
                  ? (e.problem.detail ?? e.problem.title)
                  : t('errors.unexpected');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section
        v-if="available && (enabled.call_waiter || enabled.bill)"
        class="mt-4 space-y-2"
        data-testid="service-buttons"
    >
        <p
            v-for="r in pending"
            :key="r.id"
            class="rounded-xl bg-teal-50 p-3 text-sm text-teal-900"
            role="status"
            data-testid="service-request-status"
            :data-status="r.status"
        >
            {{
                r.status === 'acknowledged'
                    ? t(`client.service.acknowledged.${r.type}`)
                    : t(`client.service.sent.${r.type}`)
            }}
        </p>

        <form
            v-if="composing"
            class="space-y-2 rounded-xl bg-white p-3 ring-1 ring-stone-200"
            data-testid="service-request-form"
            @submit.prevent="submit"
        >
            <p v-if="composing === 'bill'" class="text-sm text-stone-600">{{ t('client.service.billHint') }}</p>
            <input
                v-model="note"
                class="w-full rounded-lg border border-stone-300 p-2"
                maxlength="200"
                :placeholder="t('client.service.note')"
                data-testid="service-request-note"
            />
            <p v-if="message" class="text-sm text-red-700" role="alert">{{ message }}</p>
            <div class="flex gap-2">
                <button
                    type="submit"
                    class="min-h-11 flex-1 rounded-xl bg-teal-700 px-4 font-semibold text-white"
                    data-testid="service-request-send"
                    :disabled="busy"
                >
                    {{ t('client.service.send') }}
                </button>
                <button type="button" class="min-h-11 rounded-xl px-4 text-stone-700" @click="composing = null">
                    {{ t('client.service.cancel') }}
                </button>
            </div>
        </form>

        <div v-else class="grid grid-cols-2 gap-2">
            <button
                v-if="enabled.call_waiter"
                type="button"
                class="min-h-11 rounded-xl bg-white px-3 font-medium ring-1 ring-stone-300 disabled:opacity-60"
                data-testid="call-waiter"
                :disabled="pendingOf('call_waiter') !== null"
                @click="composing = 'call_waiter'"
            >
                {{ t('client.service.callWaiter') }}
            </button>
            <button
                v-if="enabled.bill"
                type="button"
                class="min-h-11 rounded-xl bg-white px-3 font-medium ring-1 ring-stone-300 disabled:opacity-60"
                data-testid="ask-bill"
                :disabled="pendingOf('bill') !== null"
                @click="composing = 'bill'"
            >
                {{ t('client.service.askBill') }}
            </button>
        </div>
    </section>
</template>
