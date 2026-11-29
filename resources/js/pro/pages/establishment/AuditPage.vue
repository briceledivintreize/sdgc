<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import { useEstablishment } from '../../composables/useEstablishment';
import { i18nKey, useSubmit } from '../../composables/useSubmit';
import type { AuditEntry } from '../../types';

const { t, te, d } = useI18n();
const { establishment } = useEstablishment();
const { busy, message, run } = useSubmit();

const entries = ref<AuditEntry[]>([]);
const nextCursor = ref<string | null>(null);
const base = computed(() => `/establishments/${establishment.value?.id}/audit-logs`);

async function load(cursor: string | null = null): Promise<void> {
    const url = cursor ? `${base.value}?cursor=${encodeURIComponent(cursor)}` : base.value;
    const result = await run(() => apiFetch<{ data: AuditEntry[]; next_cursor: string | null }>(url));
    if (result) {
        entries.value = cursor ? [...entries.value, ...result.data] : result.data;
        nextCursor.value = result.next_cursor;
    }
}

onMounted(() => load());

function actionLabel(action: string): string {
    const key = `pro.auditActions.${i18nKey(action)}`;
    return te(key) ? t(key) : action;
}
</script>

<template>
    <section class="card">
        <h2 class="mb-4 text-lg font-semibold">{{ t('pro.audit.title') }}</h2>
        <p v-if="message" class="alert-error" role="alert">{{ message }}</p>
        <p v-else-if="!busy && entries.length === 0">{{ t('pro.audit.empty') }}</p>

        <ol class="divide-y divide-stone-200" data-testid="audit-entries">
            <li v-for="e in entries" :key="e.id" class="flex flex-wrap justify-between gap-2 py-3">
                <div>
                    <p class="font-medium">{{ actionLabel(e.action) }}</p>
                    <p class="text-sm text-stone-600">{{ e.actor?.name ?? t('pro.audit.system') }}</p>
                </div>
                <time class="text-sm text-stone-600" :datetime="e.created_at">{{
                    d(new Date(e.created_at), 'short')
                }}</time>
            </li>
        </ol>

        <div v-if="nextCursor" class="mt-4 flex justify-center">
            <button type="button" class="btn-secondary" :disabled="busy" @click="load(nextCursor)">
                {{ t('common.loadMore') }}
            </button>
        </div>
    </section>
</template>
