<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { formatApiMoney, fractionDigitsOf, translated } from '@shared/money';
import { indicativeMoney, optionsAreValid, unitAmountFor } from '../cart';
import type { MenuOptionGroup, MenuProduct } from '../types';

/** Fiche produit : options, quantité, remarque (cahier §4.3). */
const props = defineProps<{ product: MenuProduct; allowNotes: boolean; canOrder: boolean }>();
const emit = defineEmits<{
    close: [];
    add: [payload: { optionIds: string[]; quantity: number; note: string | null }];
}>();

const { t, locale } = useI18n();
const selected = ref<string[]>([]);
const quantity = ref(1);
const note = ref('');

const valid = computed(() => optionsAreValid(props.product, selected.value));
const linePrice = computed(() =>
    formatApiMoney(
        indicativeMoney(
            unitAmountFor(props.product, selected.value) * quantity.value,
            props.product.price.currency,
            fractionDigitsOf(props.product.price),
        ),
        locale.value,
    ),
);

function toggle(group: MenuOptionGroup, optionId: string): void {
    const inGroup = new Set(group.options.map((o) => o.id));
    if (group.max_selections === 1) {
        selected.value = [...selected.value.filter((id) => !inGroup.has(id)), optionId];
        return;
    }
    if (selected.value.includes(optionId)) {
        selected.value = selected.value.filter((id) => id !== optionId);
    } else if (selected.value.filter((id) => inGroup.has(id)).length < group.max_selections) {
        selected.value = [...selected.value, optionId];
    }
}

function rule(group: MenuOptionGroup): string {
    if (group.max_selections === 1) return t('client.menu.chooseOne');
    const min = group.is_required ? Math.max(1, group.min_selections) : group.min_selections;
    return min > 0
        ? t('client.menu.chooseBetween', { min, max: group.max_selections })
        : t('client.menu.chooseUpTo', { max: group.max_selections });
}

function add(): void {
    emit('add', { optionIds: [...selected.value], quantity: quantity.value, note: note.value.trim() || null });
}
</script>

<template>
    <div
        class="fixed inset-0 z-20 flex items-end bg-black/40"
        role="dialog"
        aria-modal="true"
        :aria-label="translated(product.name, locale)"
        @click.self="emit('close')"
    >
        <div class="max-h-[90dvh] w-full overflow-y-auto rounded-t-3xl bg-white p-5 pb-8" data-testid="product-sheet">
            <div class="flex items-start justify-between gap-4">
                <h2 class="text-xl font-semibold">{{ translated(product.name, locale) }}</h2>
                <button type="button" class="min-h-11 min-w-11 text-stone-500" @click="emit('close')">
                    <span aria-hidden="true">✕</span><span class="sr-only">{{ t('client.menu.close') }}</span>
                </button>
            </div>
            <img
                v-if="product.image"
                :src="product.image.large"
                alt=""
                class="mt-3 aspect-video w-full rounded-2xl object-cover"
            />
            <p v-if="product.description" class="mt-3 text-stone-600">
                {{ translated(product.description, locale) }}
            </p>

            <fieldset v-for="group in product.option_groups" :key="group.id" class="mt-5">
                <legend class="font-semibold">
                    {{ translated(group.name, locale) }}
                    <span v-if="group.is_required" class="ml-1 text-xs text-teal-800"
                        >({{ t('client.menu.required') }})</span
                    >
                </legend>
                <p class="text-xs text-stone-500">{{ rule(group) }}</p>
                <label
                    v-for="option in group.options"
                    :key="option.id"
                    class="mt-2 flex min-h-11 items-center justify-between gap-3 rounded-xl px-3 ring-1 ring-stone-200"
                    :class="{ 'opacity-50': !option.available }"
                >
                    <span class="flex items-center gap-3">
                        <input
                            :type="group.max_selections === 1 ? 'radio' : 'checkbox'"
                            :name="group.id"
                            :checked="selected.includes(option.id)"
                            :disabled="!option.available"
                            class="size-5 accent-teal-700"
                            @change="toggle(group, option.id)"
                        />
                        {{ translated(option.name, locale) }}
                        <span v-if="!option.available" class="text-xs">({{ t('client.menu.optionSoldOut') }})</span>
                    </span>
                    <span v-if="option.price_delta.amount > 0" class="text-sm text-stone-600"
                        >+ {{ formatApiMoney(option.price_delta, locale) }}</span
                    >
                </label>
            </fieldset>

            <label v-if="allowNotes" class="mt-5 block">
                <span class="font-semibold">{{ t('client.menu.note') }}</span>
                <textarea
                    v-model="note"
                    maxlength="200"
                    rows="2"
                    class="mt-1 w-full rounded-xl p-3 ring-1 ring-stone-300"
                    :placeholder="t('client.menu.notePlaceholder')"
                />
            </label>

            <div v-if="canOrder" class="mt-6 flex items-center gap-4">
                <div class="flex items-center gap-2" role="group" :aria-label="t('client.menu.quantity')">
                    <button
                        type="button"
                        class="min-h-11 min-w-11 rounded-full text-xl ring-1 ring-stone-300"
                        :disabled="quantity <= 1"
                        :aria-label="t('client.menu.decrease')"
                        @click="quantity--"
                    >
                        −
                    </button>
                    <span class="w-6 text-center font-semibold" data-testid="sheet-quantity">{{ quantity }}</span>
                    <button
                        type="button"
                        class="min-h-11 min-w-11 rounded-full text-xl ring-1 ring-stone-300"
                        :disabled="quantity >= product.max_quantity"
                        :aria-label="t('client.menu.increase')"
                        @click="quantity++"
                    >
                        +
                    </button>
                </div>
                <button
                    type="button"
                    class="min-h-12 flex-1 rounded-xl bg-teal-700 px-4 font-semibold text-white disabled:opacity-50"
                    :disabled="!valid"
                    data-testid="add-to-cart"
                    @click="add"
                >
                    {{ t('client.menu.addToCart', { price: linePrice }) }}
                </button>
            </div>
        </div>
    </div>
</template>
