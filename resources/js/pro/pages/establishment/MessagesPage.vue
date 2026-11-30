<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { apiFetch } from '@shared/api';
import LiveBadge from '@shared/components/LiveBadge.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import { useStaffLive } from '../../composables/useStaffLive';
import type { ConversationDetail, ConversationSummary } from '../../types';

/**
 * Messages des clients (cahier §8.3 ; R157 à R163) : liste des échanges, non lus en
 * tête, réponse, clôture. Les messages n'agissent jamais sur la commande (R162).
 */
const { t, d } = useI18n();
const route = useRoute();
const router = useRouter();
const { establishment } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);

const list = ref<ConversationSummary[]>([]);
const unread = ref(0);
const selected = ref<ConversationDetail | null>(null);
const selectedId = computed(() => (typeof route.query.c === 'string' ? route.query.c : null));
const reply = ref('');
const action = useSubmit();

async function loadSelected(): Promise<void> {
    if (!selectedId.value) {
        selected.value = null;
        return;
    }
    const result = await action.run(() =>
        apiFetch<{ data: ConversationDetail }>(`${base.value}/conversations/${selectedId.value}`),
    );
    selected.value = result?.data ?? null;
}

async function resync(): Promise<boolean> {
    try {
        const result = await apiFetch<{ data: ConversationSummary[]; meta: { unread: number } }>(
            `${base.value}/conversations`,
        );
        list.value = result.data;
        unread.value = result.meta.unread;
        // Ouvrir l'échange vaut lecture : on le recharge pour voir les nouveaux messages.
        if (selectedId.value) await loadSelected();
        return true;
    } catch {
        return false;
    }
}

const live = useStaffLive({
    channel: () => (establishment.value ? `establishment.${establishment.value.id}.floor` : null),
    events: ['CustomerMessageReceived', 'ConversationUpdated'],
    resync,
});

watch(selectedId, async () => {
    reply.value = '';
    await loadSelected();
    void resync();
});

function open(id: string): void {
    void router.replace({ query: { c: id } });
}

async function send(): Promise<void> {
    if (!selected.value || reply.value.trim() === '') return;
    const result = await action.run(() =>
        apiFetch<{ data: ConversationDetail }>(`${base.value}/conversations/${selected.value?.id}/messages`, {
            method: 'POST',
            body: { body: reply.value.trim() },
        }),
    );
    if (result) {
        selected.value = result.data;
        reply.value = '';
        void resync();
    }
}

async function setStatus(status: 'close' | 'reopen'): Promise<void> {
    if (!selected.value) return;
    const result = await action.run(() =>
        apiFetch<{ data: ConversationDetail }>(`${base.value}/conversations/${selected.value?.id}/${status}`, {
            method: 'POST',
        }),
    );
    if (result) {
        selected.value = result.data;
        void resync();
    }
}
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('pro.messages.title') }}
                <span
                    v-if="unread > 0"
                    class="ml-1 rounded-full bg-red-600 px-2 text-sm text-white"
                    data-testid="messages-unread"
                    >{{ unread }}</span
                >
            </h2>
            <LiveBadge :state="live.state.value" :last-synced-at="live.lastSyncedAt.value" />
        </div>
        <p class="hint">{{ t('pro.messages.hint') }}</p>
        <p v-if="action.message.value" class="alert-error" role="alert">{{ action.message.value }}</p>

        <div class="grid gap-4 lg:grid-cols-[20rem_1fr]">
            <section class="card p-0">
                <p v-if="list.length === 0" class="p-4 text-sm text-stone-500">{{ t('pro.messages.empty') }}</p>
                <ul class="divide-y divide-stone-200" data-testid="conversation-list">
                    <li v-for="c in list" :key="c.id">
                        <button
                            type="button"
                            :class="[
                                'min-h-11 w-full px-4 py-3 text-left hover:bg-stone-50',
                                c.id === selectedId ? 'bg-teal-50' : '',
                            ]"
                            :data-unread="c.unread"
                            data-testid="conversation-item"
                            @click="open(c.id)"
                        >
                            <span class="flex items-center justify-between gap-2">
                                <strong>{{ t('pro.messages.order', { number: c.order_number ?? '—' }) }}</strong>
                                <span
                                    v-if="c.unread > 0"
                                    class="rounded-full bg-red-600 px-2 text-xs font-bold text-white"
                                    >{{ t('pro.messages.unread', { n: c.unread }, c.unread) }}</span
                                >
                                <span v-else-if="c.status === 'closed'" class="text-xs text-stone-500">{{
                                    t('pro.messages.closed')
                                }}</span>
                            </span>
                            <span v-if="c.table" class="block text-sm text-stone-600"
                                >{{ c.table.name }} · {{ c.table.area }}</span
                            >
                            <span v-if="c.last_message" class="block truncate text-sm text-stone-500">{{
                                c.last_message.body
                            }}</span>
                        </button>
                    </li>
                </ul>
            </section>

            <section class="card space-y-3" data-testid="conversation-detail">
                <p v-if="!selected" class="text-sm text-stone-500">{{ t('pro.messages.select') }}</p>
                <template v-else>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold">
                            {{ t('pro.messages.order', { number: selected.order_number ?? '—' }) }}
                            <template v-if="selected.table"> · {{ selected.table.name }}</template>
                        </h3>
                        <button
                            v-if="selected.status === 'open'"
                            type="button"
                            class="btn-secondary"
                            data-testid="conversation-close"
                            @click="setStatus('close')"
                        >
                            {{ t('pro.messages.close') }}
                        </button>
                        <button
                            v-else
                            type="button"
                            class="btn-secondary"
                            data-testid="conversation-reopen"
                            @click="setStatus('reopen')"
                        >
                            {{ t('pro.messages.reopen') }}
                        </button>
                    </div>
                    <ul class="max-h-[50vh] space-y-2 overflow-y-auto" aria-live="polite">
                        <li
                            v-for="m in selected.messages"
                            :key="m.id"
                            :class="[
                                'max-w-[85%] rounded-xl px-3 py-2 text-sm',
                                m.sender_type === 'staff' ? 'ml-auto bg-teal-700 text-white' : 'bg-stone-100',
                            ]"
                            :data-sender="m.sender_type"
                            data-testid="staff-chat-message"
                        >
                            <span class="block text-xs font-semibold">{{
                                m.sender_type === 'staff' ? m.author : t('pro.messages.customer')
                            }}</span>
                            <span class="break-words whitespace-pre-line">{{ m.body }}</span>
                            <span class="block text-right text-[11px] opacity-75">{{
                                d(new Date(m.created_at), 'short')
                            }}</span>
                        </li>
                    </ul>
                    <p v-if="selected.status === 'closed'" class="text-sm text-stone-600">
                        {{ t('pro.messages.closedHint') }}
                    </p>
                    <form class="space-y-2" @submit.prevent="send">
                        <label class="block">
                            <span class="label">{{ t('pro.messages.reply') }}</span>
                            <textarea
                                v-model="reply"
                                maxlength="500"
                                rows="2"
                                class="input"
                                data-testid="conversation-reply"
                            ></textarea>
                        </label>
                        <button
                            type="submit"
                            class="btn-primary"
                            :disabled="action.busy.value || reply.trim() === ''"
                            data-testid="conversation-send"
                        >
                            {{ t('pro.messages.send') }}
                        </button>
                    </form>
                </template>
            </section>
        </div>
    </div>
</template>
