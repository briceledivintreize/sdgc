<script setup lang="ts">
import ServiceButtons from '../components/ServiceButtons.vue';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { formatApiMoney, fractionDigitsOf, translated } from '@shared/money';
import ProductSheet from '../components/ProductSheet.vue';
import { addToCart, cartCount, usePersistentCart } from '../cart';
import { useMenu } from '../useMenu';
import type { MenuProduct } from '../types';

/** Menu public de la table (cahier §4.2, §4.3 ; R66 à R69). */
const { t, d, locale } = useI18n();
const route = useRoute();
const token = String(route.params.token);
const { menu, loading, error, cachedAt, load } = useMenu();
const cart = usePersistentCart(token);
const open = ref<MenuProduct | null>(null);
const activeCategory = ref<string | null>(null);

onMounted(load);

const search = ref('');

/** Recherche sans accents ni casse, sur le nom et la description (§16.2, écran 3). */
const normalize = (text: string): string => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

function matches(product: MenuProduct): boolean {
    const query = normalize(search.value.trim());
    if (!query) return true;
    const text = `${translated(product.name, locale.value)} ${translated(product.description, locale.value)}`;
    return normalize(text).includes(query);
}

const sections = computed(() =>
    (menu.value?.categories ?? [])
        .map((c) => ({
            category: c,
            products: (menu.value?.products ?? []).filter((p) => p.category_id === c.id && matches(p)),
        }))
        .filter((s) => s.products.length > 0),
);
const canOrder = computed(() => menu.value?.ordering.available ?? false);
const count = computed(() => cartCount(cart.value));

function choose(product: MenuProduct): void {
    if (product.available) open.value = product;
}

function add(payload: { optionIds: string[]; quantity: number; note: string | null }): void {
    if (!open.value) return;
    cart.value = addToCart(
        cart.value,
        open.value,
        payload.optionIds,
        payload.quantity,
        payload.note,
        fractionDigitsOf(open.value.price),
    );
    open.value = null;
}

function scrollTo(categoryId: string): void {
    activeCategory.value = categoryId;
    document.getElementById(`cat-${categoryId}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
</script>

<template>
    <section class="flex flex-1 flex-col pb-24">
        <p v-if="loading && !menu" class="my-auto text-center text-stone-600" role="status">
            {{ t('client.menu.loading') }}
        </p>

        <div
            v-else-if="error && !menu"
            class="my-auto rounded-2xl bg-white p-6 shadow-sm ring-1 ring-stone-200"
            role="alert"
        >
            <p>
                {{
                    error === 'session'
                        ? t('client.menu.sessionExpired')
                        : t(error === 'network' ? 'client.qr.network' : 'errors.unexpected')
                }}
            </p>
            <button
                v-if="error !== 'session'"
                type="button"
                class="mt-4 min-h-11 rounded-lg bg-teal-700 px-4 font-semibold text-white"
                @click="load"
            >
                {{ t('client.qr.retry') }}
            </button>
        </div>

        <template v-else-if="menu">
            <p
                v-if="menu.mode === 'test'"
                class="rounded-xl bg-red-600 p-3 text-center text-sm font-bold text-white"
                data-testid="test-banner"
            >
                {{ t('client.qr.testMode') }}
            </p>

            <header class="mt-2">
                <p class="text-sm tracking-wide text-stone-500 uppercase">{{ menu.establishment.name }}</p>
                <div class="flex items-baseline justify-between gap-2">
                    <h1 class="text-2xl font-bold">{{ menu.table.label }} {{ menu.table.name }}</h1>
                    <RouterLink :to="{ name: 'my-orders', params: { token } }" class="text-sm text-teal-800 underline">
                        {{ t('client.menu.myOrders') }}
                    </RouterLink>
                </div>
                <p class="text-xs text-stone-500">
                    {{
                        menu.prices_include_tax ? t('client.menu.pricesIncludeTax') : t('client.menu.pricesExcludeTax')
                    }}
                </p>
            </header>

            <!-- R69 : menu consultable, commande impossible, et on le dit. -->
            <p
                v-if="!canOrder"
                class="mt-3 rounded-xl bg-amber-50 p-4 text-amber-900 ring-1 ring-amber-200"
                data-testid="ordering-unavailable"
            >
                {{
                    menu.ordering.reason === 'table_unavailable'
                        ? t('client.menu.tableUnavailable')
                        : t('client.menu.ordersPaused')
                }}
            </p>

            <label class="mt-3 block">
                <span class="sr-only">{{ t('client.menu.search') }}</span>
                <input
                    v-model="search"
                    type="search"
                    class="min-h-11 w-full rounded-xl bg-white px-3 ring-1 ring-stone-300"
                    :placeholder="t('client.menu.search')"
                    data-testid="menu-search"
                />
            </label>

            <nav
                v-if="sections.length > 1"
                class="sticky top-0 z-10 -mx-4 mt-3 flex gap-2 overflow-x-auto bg-stone-50/95 px-4 py-2 backdrop-blur"
            >
                <button
                    v-for="s in sections"
                    :key="s.category.id"
                    type="button"
                    class="min-h-10 rounded-full px-4 text-sm whitespace-nowrap ring-1 ring-stone-300"
                    :class="activeCategory === s.category.id ? 'bg-teal-700 text-white ring-teal-700' : 'bg-white'"
                    @click="scrollTo(s.category.id)"
                >
                    {{ translated(s.category.name, locale) }}
                </button>
            </nav>

            <p
                v-if="cachedAt"
                class="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200"
                role="status"
                data-testid="menu-offline"
            >
                {{ t('client.offline.menu', { time: d(cachedAt, 'time') }) }}
            </p>

            <p v-if="sections.length === 0" class="mt-8 text-center text-stone-600" data-testid="menu-empty">
                {{ search.trim() ? t('client.menu.noResult') : t('client.menu.empty') }}
            </p>

            <section v-for="s in sections" :id="`cat-${s.category.id}`" :key="s.category.id" class="mt-5 scroll-mt-16">
                <h2 class="text-lg font-semibold">{{ translated(s.category.name, locale) }}</h2>
                <ul class="mt-2 space-y-3">
                    <li v-for="p in s.products" :key="p.id">
                        <button
                            type="button"
                            class="flex w-full gap-3 rounded-2xl bg-white p-3 text-left shadow-sm ring-1 ring-stone-200 disabled:cursor-default"
                            :class="{ 'opacity-60': !p.available }"
                            :disabled="!p.available"
                            data-testid="menu-product"
                            @click="choose(p)"
                        >
                            <img
                                v-if="p.image"
                                :src="p.image.thumb"
                                alt=""
                                class="size-20 shrink-0 rounded-xl object-cover"
                                loading="lazy"
                            />
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span class="font-semibold">{{ translated(p.name, locale) }}</span>
                                <span v-if="p.description" class="line-clamp-2 text-sm text-stone-600">{{
                                    translated(p.description, locale)
                                }}</span>
                                <span class="mt-auto flex items-center justify-between pt-1">
                                    <span class="font-semibold text-teal-900">{{
                                        formatApiMoney(p.price, locale)
                                    }}</span>
                                    <span
                                        v-if="!p.available && p.unavailable_reason"
                                        class="rounded-full bg-stone-200 px-2 py-0.5 text-xs"
                                        data-testid="unavailable-reason"
                                        >{{ t(`client.reasons.${p.unavailable_reason}`) }}</span
                                    >
                                    <span v-else-if="canOrder" class="text-sm font-semibold text-teal-800"
                                        >+ {{ t('client.menu.add') }}</span
                                    >
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <!-- Demandes du client (D5) -->
            <ServiceButtons class="mb-24" />

            <RouterLink
                v-if="count > 0"
                :to="{ name: 'cart', params: { token } }"
                class="fixed inset-x-4 bottom-4 z-10 mx-auto flex min-h-14 max-w-lg items-center justify-center rounded-2xl bg-teal-700 px-4 font-semibold text-white shadow-lg"
                data-testid="view-cart"
            >
                {{ t('client.menu.viewCart', { count }, count) }}
            </RouterLink>

            <ProductSheet
                v-if="open"
                :product="open"
                :allow-notes="menu.ordering.allow_notes"
                :can-order="canOrder"
                @close="open = null"
                @add="add"
            />
        </template>
    </section>
</template>
