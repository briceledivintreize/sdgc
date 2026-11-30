<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import { translated } from '@shared/money';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { StockItem, StockMovement, StockMovementType, StockUnit, Translatable } from '../../types';

/**
 * Stocks (cahier §10 ; R164 à R168) : articles, mouvements, inventaire. Les quantités
 * sont saisies et affichées en décimaux exacts (chaînes) : jamais de flottant.
 */
const UNITS: StockUnit[] = ['piece', 'g', 'kg', 'ml', 'l'];
const MANUAL: Exclude<StockMovementType, 'adjustment'>[] = ['receipt', 'usage', 'loss'];

const { t, d, locale } = useI18n();
const { establishment, can } = useEstablishment();
const base = computed(() => `/establishments/${establishment.value?.id}`);

const items = ref<StockItem[]>([]);
const meta = ref({ can_move: false, can_manage: false, low: 0 });
const products = ref<{ id: string; name: Translatable }[]>([]);
const load = useSubmit();
const action = useSubmit();

const form = reactive({ name: '', unit: 'kg' as StockUnit, threshold: '', product_id: '' });
const moving = reactive({
    itemId: '',
    type: 'receipt' as (typeof MANUAL)[number],
    quantity: '',
    reason: '',
    reference: '',
});
const historyOf = ref<string | null>(null);
const history = ref<StockMovement[]>([]);
const counting = ref(false);
const counted = reactive<Record<string, string>>({});
const countNote = ref('');
const notice = ref<string | null>(null);

const active = computed(() => items.value.filter((i) => i.status === 'active'));

async function refresh(): Promise<void> {
    const result = await load.run(() =>
        apiFetch<{ data: StockItem[]; meta: typeof meta.value }>(`${base.value}/stock-items`),
    );
    if (!result) return;
    items.value = result.data;
    meta.value = result.meta;
}

onMounted(async () => {
    await refresh();
    if (meta.value.can_manage && can('catalog.view')) {
        const result = await apiFetch<{ data: { id: string; name: Translatable }[] }>(`${base.value}/products`).catch(
            () => null,
        );
        products.value = result?.data ?? [];
    }
});

async function create(): Promise<void> {
    const result = await action.run(() =>
        apiFetch(`${base.value}/stock-items`, {
            method: 'POST',
            body: {
                name: form.name,
                unit: form.unit,
                threshold: form.threshold === '' ? null : form.threshold,
                product_id: form.product_id === '' ? null : form.product_id,
            },
        }),
    );
    if (result) {
        Object.assign(form, { name: '', threshold: '', product_id: '' });
        await refresh();
    }
}

async function setStatus(item: StockItem, status: StockItem['status']): Promise<void> {
    if (
        await action.run(() => apiFetch(`${base.value}/stock-items/${item.id}`, { method: 'PATCH', body: { status } }))
    ) {
        await refresh();
    }
}

function startMove(item: StockItem): void {
    Object.assign(moving, { itemId: item.id, type: 'receipt', quantity: '', reason: '', reference: '' });
}

async function recordMove(): Promise<void> {
    const result = await action.run(() =>
        apiFetch(`${base.value}/stock-items/${moving.itemId}/movements`, {
            method: 'POST',
            body: {
                type: moving.type,
                quantity: moving.quantity,
                reason: moving.reason || null,
                reference: moving.reference || null,
            },
        }),
    );
    if (result) {
        const id = moving.itemId;
        moving.itemId = '';
        await refresh();
        if (historyOf.value === id) await showHistory(id);
    }
}

async function showHistory(id: string): Promise<void> {
    if (historyOf.value === id && history.value.length > 0 && moving.itemId !== id) {
        historyOf.value = null;
        return;
    }
    const result = await action.run(() =>
        apiFetch<{ data: StockMovement[] }>(`${base.value}/stock-items/${id}/movements`),
    );
    historyOf.value = id;
    history.value = result?.data ?? [];
}

function startCount(): void {
    counting.value = true;
    notice.value = null;
    for (const key of Object.keys(counted)) delete counted[key];
    countNote.value = '';
}

async function saveCount(): Promise<void> {
    const lines = Object.entries(counted)
        .filter(([, value]) => value.trim() !== '')
        .map(([stock_item_id, value]) => ({ stock_item_id, counted: value.trim() }));
    if (lines.length === 0) return;
    const result = await action.run(() =>
        apiFetch(`${base.value}/stock-counts`, { method: 'POST', body: { lines, note: countNote.value || null } }),
    );
    if (result) {
        counting.value = false;
        notice.value = t('pro.stocks.countDone');
        await refresh();
    }
}
</script>

<template>
    <div class="space-y-6">
        <section class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold">{{ t('pro.stocks.title') }}</h2>
            <button
                v-if="meta.can_move && active.length > 0 && !counting"
                type="button"
                class="btn-secondary"
                data-testid="stock-count-start"
                @click="startCount"
            >
                {{ t('pro.stocks.count') }}
            </button>
        </section>
        <p class="hint">{{ t('pro.stocks.hint') }}</p>
        <p v-if="load.message.value" class="alert-error" role="alert">{{ load.message.value }}</p>
        <p v-if="action.message.value" class="alert-error" role="alert" data-testid="stock-error">
            {{ action.message.value }}
        </p>
        <p v-if="notice" class="rounded bg-emerald-50 p-3 text-sm text-emerald-900" role="status">{{ notice }}</p>

        <form v-if="counting" class="card space-y-3" data-testid="stock-count" @submit.prevent="saveCount">
            <h3 class="font-semibold">{{ t('pro.stocks.count') }}</h3>
            <p class="hint">{{ t('pro.stocks.countHint') }}</p>
            <div v-for="item in active" :key="item.id" class="flex flex-wrap items-center gap-3">
                <span class="min-w-40 flex-1">
                    {{ item.name }}
                    <span class="text-sm text-stone-500"
                        >({{ item.quantity }} {{ t(`pro.stocks.units.${item.unit}`) }})</span
                    >
                </span>
                <input
                    v-model="counted[item.id]"
                    inputmode="decimal"
                    class="input w-32"
                    :aria-label="`${t('pro.stocks.counted')} — ${item.name}`"
                    :data-testid="`stock-count-${item.name}`"
                />
            </div>
            <label class="block">
                <span class="label">{{ t('pro.stocks.countNote') }}</span>
                <input v-model="countNote" class="input" maxlength="255" />
            </label>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary" :disabled="action.busy.value" data-testid="stock-count-save">
                    {{ t('pro.stocks.countSave') }}
                </button>
                <button type="button" class="btn-secondary" @click="counting = false">
                    {{ t('common.cancel') }}
                </button>
            </div>
        </form>

        <section class="card p-0">
            <p v-if="items.length === 0 && !load.busy.value" class="p-4 text-sm text-stone-500">
                {{ t('pro.stocks.empty') }}
            </p>
            <ul class="divide-y divide-stone-200" data-testid="stock-list">
                <li
                    v-for="item in items"
                    :key="item.id"
                    class="space-y-2 p-4"
                    :data-low="item.is_low"
                    :data-testid="`stock-item-${item.name}`"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        <strong class="flex-1">{{ item.name }}</strong>
                        <span v-if="item.status === 'archived'" class="text-sm text-stone-500">{{
                            t('pro.stocks.archived')
                        }}</span>
                        <span
                            v-else-if="item.is_low"
                            class="rounded-full bg-red-100 px-2 text-sm font-medium text-red-800"
                            data-testid="stock-low"
                            >{{ t('pro.stocks.low') }}</span
                        >
                        <span class="font-mono text-lg" data-testid="stock-quantity"
                            >{{ item.quantity }} {{ t(`pro.stocks.units.${item.unit}`) }}</span
                        >
                    </div>
                    <p v-if="item.threshold !== null" class="text-sm text-stone-600">
                        {{ t('pro.stocks.threshold') }} : {{ item.threshold }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-if="meta.can_move && item.status === 'active'"
                            type="button"
                            class="btn-secondary"
                            data-testid="stock-move"
                            @click="startMove(item)"
                        >
                            {{ t('pro.stocks.move') }}
                        </button>
                        <button
                            type="button"
                            class="btn-secondary"
                            data-testid="stock-history"
                            @click="showHistory(item.id)"
                        >
                            {{ t('pro.stocks.history') }}
                        </button>
                        <button
                            v-if="meta.can_manage"
                            type="button"
                            class="btn-secondary"
                            @click="setStatus(item, item.status === 'active' ? 'archived' : 'active')"
                        >
                            {{ item.status === 'active' ? t('pro.stocks.archive') : t('pro.stocks.restore') }}
                        </button>
                    </div>

                    <form
                        v-if="moving.itemId === item.id"
                        class="grid gap-2 rounded-lg bg-stone-50 p-3 sm:grid-cols-2"
                        data-testid="stock-move-form"
                        @submit.prevent="recordMove"
                    >
                        <label class="block">
                            <span class="label">{{ t('pro.stocks.type') }}</span>
                            <select v-model="moving.type" class="input" data-testid="stock-move-type">
                                <option v-for="type in MANUAL" :key="type" :value="type">
                                    {{ t(`pro.stocks.types.${type}`) }}
                                </option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="label"
                                >{{ t('pro.stocks.quantity') }} ({{ t(`pro.stocks.units.${item.unit}`) }})</span
                            >
                            <input
                                v-model="moving.quantity"
                                inputmode="decimal"
                                class="input"
                                required
                                data-testid="stock-move-quantity"
                            />
                        </label>
                        <label class="block">
                            <span class="label">{{ t('pro.stocks.reason') }}</span>
                            <input
                                v-model="moving.reason"
                                class="input"
                                maxlength="255"
                                :required="moving.type === 'loss'"
                                data-testid="stock-move-reason"
                            />
                        </label>
                        <label class="block">
                            <span class="label">{{ t('pro.stocks.reference') }}</span>
                            <input v-model="moving.reference" class="input" maxlength="120" />
                        </label>
                        <div class="flex gap-2 sm:col-span-2">
                            <button
                                type="submit"
                                class="btn-primary"
                                :disabled="action.busy.value"
                                data-testid="stock-move-save"
                            >
                                {{ t('pro.stocks.record') }}
                            </button>
                            <button type="button" class="btn-secondary" @click="moving.itemId = ''">
                                {{ t('common.cancel') }}
                            </button>
                        </div>
                    </form>

                    <div v-if="historyOf === item.id" class="rounded-lg bg-stone-50 p-3" data-testid="stock-movements">
                        <p v-if="history.length === 0" class="text-sm text-stone-500">
                            {{ t('pro.stocks.noHistory') }}
                        </p>
                        <ul class="divide-y divide-stone-200 text-sm">
                            <li v-for="m in history" :key="m.id" class="flex flex-wrap justify-between gap-2 py-1">
                                <span
                                    >{{ d(new Date(m.created_at), 'short') }} · {{ t(`pro.stocks.types.${m.type}`)
                                    }}<template v-if="m.reason"> · {{ m.reason }}</template
                                    ><template v-if="m.reference"> · {{ m.reference }}</template
                                    ><template v-if="m.created_by"> · {{ m.created_by }}</template></span
                                >
                                <span class="font-mono"
                                    >{{ m.delta.startsWith('-') ? m.delta : `+${m.delta}` }} →
                                    {{ m.quantity_after }}</span
                                >
                            </li>
                        </ul>
                    </div>
                </li>
            </ul>
        </section>

        <form
            v-if="meta.can_manage"
            class="card grid gap-3 sm:grid-cols-2"
            data-testid="stock-create"
            @submit.prevent="create"
        >
            <h3 class="font-semibold sm:col-span-2">{{ t('pro.stocks.add') }}</h3>
            <label class="block">
                <span class="label">{{ t('pro.stocks.name') }}</span>
                <input v-model="form.name" class="input" maxlength="80" required data-testid="stock-name" />
                <span v-if="action.errorFor('name')" class="text-sm text-red-700">{{ action.errorFor('name') }}</span>
            </label>
            <label class="block">
                <span class="label">{{ t('pro.stocks.unit') }}</span>
                <select v-model="form.unit" class="input" data-testid="stock-unit">
                    <option v-for="unit in UNITS" :key="unit" :value="unit">{{ t(`pro.stocks.units.${unit}`) }}</option>
                </select>
            </label>
            <label class="block">
                <span class="label">{{ t('pro.stocks.threshold') }} ({{ t('common.optional') }})</span>
                <input v-model="form.threshold" inputmode="decimal" class="input" data-testid="stock-threshold" />
                <span v-if="action.errorFor('threshold')" class="text-sm text-red-700">{{
                    action.errorFor('threshold')
                }}</span>
            </label>
            <label class="block">
                <span class="label">{{ t('pro.stocks.product') }}</span>
                <select v-model="form.product_id" class="input">
                    <option value="">{{ t('pro.stocks.noProduct') }}</option>
                    <option v-for="p in products" :key="p.id" :value="p.id">{{ translated(p.name, locale) }}</option>
                </select>
            </label>
            <div class="sm:col-span-2">
                <button type="submit" class="btn-primary" :disabled="action.busy.value" data-testid="stock-create-save">
                    {{ t('pro.stocks.create') }}
                </button>
            </div>
        </form>
    </div>
</template>
