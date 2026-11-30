<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, NetworkError, apiFetch } from '@shared/api';
import { useLiveChannel, type ChannelAuthorizer } from '@shared/realtime';

/**
 * Échange avec l'établissement à propos de la commande (cahier §8.3 ; R157 à R163).
 * Accès par le seul jeton de suivi ; un message ne modifie jamais la commande (R162).
 * La connexion temps réel est partagée avec la page de suivi (même canal, même autorisation).
 */
interface ChatMessage {
    id: string;
    sender_type: 'customer' | 'staff';
    author: string | null;
    body: string;
    read_at: string | null;
    created_at: string;
}

const props = defineProps<{
    trackingToken: string;
    channel: string | null;
    authorize: ChannelAuthorizer;
}>();

const MAX = 500;
const { t, d } = useI18n();
const status = ref<'open' | 'closed'>('open');
const messages = ref<ChatMessage[]>([]);
const loaded = ref(false);
const expanded = ref(false);
const body = ref('');
const busy = ref(false);
const error = ref<string | null>(null);
const path = computed(() => `/public/orders/${encodeURIComponent(props.trackingToken)}/messages`);
const unread = computed(() => messages.value.filter((m) => m.sender_type === 'staff' && !m.read_at).length);

async function resync(): Promise<boolean> {
    try {
        const result = await apiFetch<{ data: { status: 'open' | 'closed'; messages: ChatMessage[] } }>(path.value);
        status.value = result.data.status;
        messages.value = result.data.messages;
        loaded.value = true;
        return true;
    } catch {
        return false;
    }
}

useLiveChannel({
    channel: () => props.channel,
    events: ['ConversationUpdated'],
    authorize: props.authorize,
    resync,
});

async function send(): Promise<void> {
    const text = body.value.trim();
    if (!text || busy.value) return;
    busy.value = true;
    error.value = null;
    try {
        const result = await apiFetch<{ data: { status: 'open' | 'closed'; messages: ChatMessage[] } }>(path.value, {
            method: 'POST',
            body: { body: text },
        });
        status.value = result.data.status;
        messages.value = result.data.messages;
        body.value = '';
    } catch (e) {
        if (e instanceof NetworkError) error.value = t('errors.network');
        else if (e instanceof ApiError && e.status === 429) error.value = t('client.chat.tooFast');
        else if (e instanceof ApiError && ['conversation_closed', 'conversation_limit'].includes(e.code))
            error.value = t(`client.chat.errors.${e.code}`);
        else if (e instanceof ApiError) error.value = e.problem.errors?.body?.[0] ?? e.message;
        else error.value = t('errors.unexpected');
        void resync();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section class="mt-4 rounded-2xl bg-white p-4 ring-1 ring-stone-200" data-testid="order-chat">
        <button
            type="button"
            class="flex min-h-11 w-full items-center justify-between gap-2 text-left font-semibold"
            :aria-expanded="expanded"
            data-testid="chat-toggle"
            @click="expanded = !expanded"
        >
            <span>{{ t('client.chat.title') }}</span>
            <span
                v-if="unread > 0"
                class="rounded-full bg-teal-700 px-2 text-sm text-white"
                data-testid="chat-unread"
                >{{ unread }}</span
            >
        </button>

        <div v-if="expanded" class="mt-2 space-y-3">
            <p class="text-sm text-stone-600">{{ t('client.chat.hint') }}</p>
            <p v-if="loaded && messages.length === 0" class="text-sm text-stone-500">{{ t('client.chat.empty') }}</p>
            <ul class="max-h-80 space-y-2 overflow-y-auto" aria-live="polite" data-testid="chat-messages">
                <li
                    v-for="m in messages"
                    :key="m.id"
                    :class="[
                        'max-w-[85%] rounded-2xl px-3 py-2 text-sm',
                        m.sender_type === 'customer' ? 'ml-auto bg-teal-700 text-white' : 'bg-stone-100 text-stone-900',
                    ]"
                    :data-sender="m.sender_type"
                    data-testid="chat-message"
                >
                    <span v-if="m.sender_type === 'staff'" class="block text-xs font-semibold">{{
                        m.author || t('client.chat.staff')
                    }}</span>
                    <span class="break-words whitespace-pre-line">{{ m.body }}</span>
                    <span class="mt-1 block text-right text-[11px] opacity-75">{{
                        d(new Date(m.created_at), 'time')
                    }}</span>
                </li>
            </ul>

            <p
                v-if="status === 'closed'"
                class="rounded-xl bg-stone-100 p-3 text-sm text-stone-700"
                data-testid="chat-closed"
            >
                {{ t('client.chat.errors.conversation_closed') }}
            </p>
            <form v-else class="space-y-2" @submit.prevent="send">
                <label class="sr-only" for="chat-body">{{ t('client.chat.label') }}</label>
                <textarea
                    id="chat-body"
                    v-model="body"
                    :maxlength="MAX"
                    rows="2"
                    class="w-full rounded-xl border border-stone-300 p-3 text-base"
                    :placeholder="t('client.chat.placeholder')"
                    data-testid="chat-input"
                ></textarea>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-stone-500">{{ body.length }}/{{ MAX }}</span>
                    <button
                        type="submit"
                        class="min-h-11 rounded-xl bg-teal-700 px-4 font-semibold text-white disabled:opacity-50"
                        :disabled="busy || body.trim() === ''"
                        data-testid="chat-send"
                    >
                        {{ t('client.chat.send') }}
                    </button>
                </div>
            </form>
            <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm text-red-900" role="alert" data-testid="chat-error">
                {{ error }}
            </p>
        </div>
    </section>
</template>
