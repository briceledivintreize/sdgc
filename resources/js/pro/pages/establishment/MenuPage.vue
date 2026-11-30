<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@shared/api';
import { formatMoney, translated } from '@shared/money';
import FormField from '../../components/FormField.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type { Category, ProductStatus, ProductSummary } from '../../types';

/**
 * Menu (cahier §6) : catégories et produits. Publier / masquer exige
 * catalog.manage ; épuisé / disponible exige products.toggle_availability (§6.4).
 */
const { t, locale } = useI18n();
const { establishment, can } = useEstablishment();
const loader = useSubmit();
const acting = useSubmit();
const categoryForm = useSubmit();

const base = computed(() => `/establishments/${establishment.value?.id}`);
const categories = ref<Category[]>([]);
const products = ref<ProductSummary[]>([]);
const selected = ref<string | null>(null);
const newCategory = ref({ name: '', parent_id: '' });

const topLevel = computed(() => categories.value.filter((c) => c.parent_id === null));
const childrenOf = (id: string) => categories.value.filter((c) => c.parent_id === id);
const productsOf = computed(() => products.value.filter((p) => p.category_id === selected.value));
const name = (value: Category['name']) => translated(value, locale.value);

async function load(): Promise<void> {
    await loader.run(async () => {
        const [c, p] = await Promise.all([
            apiFetch<{ data: Category[] }>(`${base.value}/categories`),
            apiFetch<{ data: ProductSummary[] }>(`${base.value}/products`),
        ]);
        categories.value = c.data;
        products.value = p.data;
        if (!selected.value || !c.data.some((x) => x.id === selected.value)) selected.value = c.data[0]?.id ?? null;
    });
}

onMounted(load);

async function act(action: () => Promise<unknown>): Promise<void> {
    await acting.run(action);
    await load();
}

async function addCategory(): Promise<void> {
    await categoryForm.run(() =>
        apiFetch(`${base.value}/categories`, {
            method: 'POST',
            body: {
                name: { [establishment.value?.locale ?? 'fr']: newCategory.value.name },
                parent_id: newCategory.value.parent_id || null,
            },
        }),
    );
    if (!categoryForm.message.value && Object.keys(categoryForm.fieldErrors.value).length === 0) {
        newCategory.value = { name: '', parent_id: '' };
        await load();
    }
}

const toggleCategory = (c: Category) =>
    act(() =>
        apiFetch(`${base.value}/categories/${c.id}`, {
            method: 'PATCH',
            body: { status: c.status === 'active' ? 'hidden' : 'active' },
        }),
    );
const deleteCategory = (c: Category) => act(() => apiFetch(`${base.value}/categories/${c.id}`, { method: 'DELETE' }));
const setStatus = (p: ProductSummary, status: ProductStatus) =>
    act(() => apiFetch(`${base.value}/products/${p.id}/availability`, { method: 'PUT', body: { status } }));

const statusStyle: Record<ProductStatus, string> = {
    available: 'bg-emerald-100 text-emerald-900',
    sold_out: 'bg-amber-100 text-amber-900',
    hidden: 'bg-stone-200 text-stone-700',
};
</script>

<template>
    <div class="space-y-6">
        <p v-if="loader.message.value" class="alert-error" role="alert">{{ loader.message.value }}</p>
        <p v-if="acting.message.value" class="alert-error" role="alert" data-testid="menu-error">
            {{ acting.message.value }}
        </p>

        <div class="flex flex-wrap justify-end gap-2">
            <RouterLink :to="{ name: 'establishment.menu.settings' }" class="btn-secondary">{{
                t('pro.menu.settings')
            }}</RouterLink>
            <RouterLink
                v-if="can('catalog.manage') && selected"
                :to="{
                    name: 'establishment.menu.product',
                    params: { productId: 'nouveau' },
                    query: { category: selected },
                }"
                class="btn-primary"
            >
                {{ t('pro.menu.newProduct') }}
            </RouterLink>
        </div>

        <div class="grid gap-6 lg:grid-cols-[18rem_1fr]">
            <!-- Catégories -->
            <aside class="card space-y-3">
                <h2 class="text-lg font-semibold">{{ t('pro.menu.categories') }}</h2>
                <p
                    v-if="!loader.busy.value && categories.length === 0"
                    class="text-sm text-stone-600"
                    data-testid="menu-empty"
                >
                    {{ t('pro.menu.noCategory') }}
                </p>
                <ul class="space-y-1" data-testid="categories">
                    <template v-for="c in topLevel" :key="c.id">
                        <li v-for="item in [c, ...childrenOf(c.id)]" :key="item.id" :class="{ 'pl-5': item.parent_id }">
                            <button
                                type="button"
                                class="flex min-h-11 w-full items-center justify-between rounded-lg px-3 text-left"
                                :class="
                                    selected === item.id
                                        ? 'bg-teal-50 font-semibold text-teal-900'
                                        : 'hover:bg-stone-50'
                                "
                                @click="selected = item.id"
                            >
                                <span>{{ name(item.name) }}</span>
                                <span v-if="item.status === 'hidden'" class="badge">{{
                                    t('pro.menu.hiddenCategory')
                                }}</span>
                            </button>
                        </li>
                    </template>
                </ul>

                <form
                    v-if="can('catalog.manage')"
                    class="space-y-2 border-t border-stone-200 pt-3"
                    novalidate
                    @submit.prevent="addCategory"
                >
                    <FormField v-slot="f" :label="t('pro.menu.newCategory')" :error="categoryForm.errorFor('name')">
                        <input :id="f.id" v-model="newCategory.name" class="input" required :aria-invalid="f.invalid" />
                    </FormField>
                    <FormField v-slot="f" :label="t('pro.menu.subcategoryOf')">
                        <select :id="f.id" v-model="newCategory.parent_id" class="input">
                            <option value="">{{ t('pro.menu.none') }}</option>
                            <option v-for="c in topLevel" :key="c.id" :value="c.id">{{ name(c.name) }}</option>
                        </select>
                    </FormField>
                    <p v-if="categoryForm.message.value" class="alert-error" role="alert">
                        {{ categoryForm.message.value }}
                    </p>
                    <button type="submit" class="btn-secondary w-full" :disabled="categoryForm.busy.value">
                        {{ t('pro.menu.addCategory') }}
                    </button>
                </form>
            </aside>

            <!-- Produits de la catégorie -->
            <section class="space-y-3">
                <template v-if="selected">
                    <div v-if="can('catalog.manage')" class="flex flex-wrap gap-2">
                        <button
                            v-for="c in categories.filter((x) => x.id === selected)"
                            :key="c.id"
                            type="button"
                            class="btn-secondary"
                            :disabled="acting.busy.value"
                            @click="toggleCategory(c)"
                        >
                            {{ c.status === 'active' ? t('pro.menu.hideCategory') : t('pro.menu.showCategory') }}
                        </button>
                        <button
                            v-if="productsOf.length === 0 && childrenOf(selected).length === 0"
                            type="button"
                            class="btn-danger"
                            :disabled="acting.busy.value"
                            @click="deleteCategory(categories.find((x) => x.id === selected)!)"
                        >
                            {{ t('pro.menu.deleteCategory') }}
                        </button>
                    </div>

                    <p v-if="productsOf.length === 0" class="card text-stone-600">{{ t('pro.menu.noProduct') }}</p>
                    <ul class="grid gap-3 md:grid-cols-2" data-testid="products">
                        <li
                            v-for="p in productsOf"
                            :key="p.id"
                            class="card flex gap-3"
                            :data-testid="`product-${name(p.name)}`"
                        >
                            <img
                                v-if="p.image"
                                :src="p.image.small"
                                alt=""
                                class="size-20 shrink-0 rounded-lg object-cover"
                                loading="lazy"
                            />
                            <div class="min-w-0 flex-1 space-y-2">
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="font-semibold">{{ name(p.name) }}</h3>
                                    <span
                                        :class="['badge', statusStyle[p.availability_status]]"
                                        data-testid="product-status"
                                    >
                                        {{ t(`pro.menu.statuses.${p.availability_status}`) }}
                                    </span>
                                </div>
                                <p class="text-sm font-medium" data-testid="product-price">
                                    {{ formatMoney(p.price.decimal, p.price.currency, locale) }}
                                </p>
                                <p class="text-xs" :class="p.orderable_now ? 'text-emerald-800' : 'text-stone-500'">
                                    {{
                                        p.orderable_now
                                            ? t('pro.menu.orderableNow')
                                            : t(`pro.menu.reasons.${p.unavailable_reason}`)
                                    }}
                                </p>
                                <div class="flex flex-wrap gap-2">
                                    <template v-if="p.availability_status === 'hidden'">
                                        <button
                                            v-if="can('catalog.manage')"
                                            type="button"
                                            class="btn-primary"
                                            :disabled="acting.busy.value"
                                            @click="setStatus(p, 'available')"
                                        >
                                            {{ t('pro.menu.publish') }}
                                        </button>
                                    </template>
                                    <template v-else>
                                        <button
                                            v-if="can('products.toggle_availability')"
                                            type="button"
                                            class="btn-secondary"
                                            :disabled="acting.busy.value"
                                            @click="
                                                setStatus(
                                                    p,
                                                    p.availability_status === 'available' ? 'sold_out' : 'available',
                                                )
                                            "
                                        >
                                            {{
                                                p.availability_status === 'available'
                                                    ? t('pro.menu.soldOut')
                                                    : t('pro.menu.backInStock')
                                            }}
                                        </button>
                                        <button
                                            v-if="can('catalog.manage')"
                                            type="button"
                                            class="btn-secondary"
                                            :disabled="acting.busy.value"
                                            @click="setStatus(p, 'hidden')"
                                        >
                                            {{ t('pro.menu.hide') }}
                                        </button>
                                    </template>
                                    <RouterLink
                                        v-if="can('catalog.manage')"
                                        :to="{ name: 'establishment.menu.product', params: { productId: p.id } }"
                                        class="btn-secondary"
                                    >
                                        {{ t('pro.menu.edit') }}
                                    </RouterLink>
                                </div>
                            </div>
                        </li>
                    </ul>
                </template>
                <p v-else-if="categories.length > 0" class="card text-stone-600">{{ t('pro.menu.chooseCategory') }}</p>
            </section>
        </div>
    </div>
</template>
