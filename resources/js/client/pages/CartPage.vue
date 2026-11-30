<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, apiFetch, NetworkError } from '@shared/api';
import { formatApiMoney, translated, type ApiMoney } from '@shared/money';
import { uuidV4 } from '@shared/uuid';
import { cartTotalAmount, emptyCart, indicativeMoney, setQuantity, toOrderPayload, usePersistentCart } from '../cart';
import { rememberOrder } from '../recentOrders';
import { useMenu } from '../useMenu';
import type { CustomerOrder, LineViolation } from '../types';

/**
 * Panier et confirmation (cahier §4.4, §12.4 ; R70 à R75 ; scénarios 6 et 7).
 * - Le serveur chiffre le panier (devis) : taxes et total affichés sont les siens.
 *   Sans réseau, un total indicatif est montré, présenté comme tel.
 * - La clé d'idempotence est créée AVANT l'envoi et conservée : un nouvel essai
 *   après une coupure renvoie la même commande, jamais une deuxième.
 * - Serveur injoignable = commande NON envoyée, et on le dit (§0.1 r.8).
 */
const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const token = String(route.params.token);
const cart = usePersistentCart(token);
const { menu, load } = useMenu();

const sending = ref(false);
const failure = ref<'network' | 'items' | 'conflict' | 'session' | 'other' | null>(null);
const failureDetail = ref<string | null>(null);
const violations = ref<LineViolation[]>([]);

interface Quote {
    subtotal: ApiMoney;
    tax_total: ApiMoney;
    total: ApiMoney;
    prices_include_tax: boolean;
}

/** Devis du serveur pour l'état ACTUEL du panier (null tant qu'il n'est pas connu). */
const quote = ref<Quote | null>(null);
let quoteTimer: ReturnType<typeof setTimeout> | undefined;
let quoteRequest = 0;

async function requestQuote(): Promise<void> {
    const current = ++quoteRequest;
    quote.value = null;
    if (cart.value.lines.length === 0 || !canOrder.value) return;
    try {
        const result = await apiFetch<{ data: Quote }>('/public/orders/quote', {
            method: 'POST',
            body: { items: toOrderPayload(cart.value).items },
        });
        if (current !== quoteRequest) return;
        quote.value = result.data;
        violations.value = [];
        if (failure.value === 'items') failure.value = null;
    } catch (e) {
        if (current !== quoteRequest) return;
        // Scénario 6 : lignes devenues indisponibles signalées avant même la confirmation.
        if (e instanceof ApiError && (e.code === 'items_unavailable' || e.code === 'order_invalid')) {
            violations.value = ((e.problem.context?.items as LineViolation[] | undefined) ?? []).slice();
            failure.value = 'items';
        }
        // Réseau ou autre refus : on garde le total indicatif ; la confirmation dira la vérité.
    }
}

function scheduleQuote(): void {
    clearTimeout(quoteTimer);
    quoteTimer = setTimeout(() => void requestQuote(), 300);
}

watch(() => JSON.stringify(cart.value.lines), scheduleQuote);

onMounted(async () => {
    if (!menu.value) await load();
    void requestQuote();
});

const lines = computed(() => cart.value.lines);
const first = computed(() => lines.value[0]);
const total = computed(() =>
    first.value
        ? formatApiMoney(
              indicativeMoney(cartTotalAmount(cart.value), first.value.currency, first.value.fractionDigits),
              locale.value,
          )
        : '',
);
const ordering = computed(() => menu.value?.ordering);
const canOrder = computed(() => ordering.value?.available ?? false);

function lineTotal(index: number): string {
    const line = lines.value[index]!;
    return formatApiMoney(
        indicativeMoney(line.unitAmount * line.quantity, line.currency, line.fractionDigits),
        locale.value,
    );
}

function violationFor(index: number): LineViolation | undefined {
    return violations.value.find((v) => v.index === index);
}

function change(key: string, quantity: number): void {
    cart.value = setQuantity(cart.value, key, quantity);
    violations.value = [];
    if (failure.value === 'items') failure.value = null;
}

/**
 * R154 : une clé d'idempotence restée dans le panier signifie qu'un envoi n'a pas été
 * confirmé (coupure, page rechargée). Rien n'est renvoyé automatiquement : on l'annonce,
 * et le client renvoie lui-même, sans risque de doublon.
 */
const pending = ref(cart.value.idempotencyKey !== null && cart.value.lines.length > 0);
const reconnected = ref(false);
const onOnline = () => {
    if (pending.value || failure.value === 'network') reconnected.value = true;
};
onMounted(() => window.addEventListener('online', onOnline));
onBeforeUnmount(() => window.removeEventListener('online', onOnline));

async function confirm(): Promise<void> {
    if (sending.value || lines.value.length === 0) return;
    sending.value = true;
    failure.value = null;
    failureDetail.value = null;

    // R75 : clé fixée et enregistrée avant l'envoi, réutilisée à chaque nouvel essai.
    if (!cart.value.idempotencyKey) cart.value = { ...cart.value, idempotencyKey: uuidV4() };

    try {
        const response = await apiFetch<{ data: CustomerOrder }>('/public/orders', {
            method: 'POST',
            body: toOrderPayload(cart.value),
            headers: { 'Idempotency-Key': cart.value.idempotencyKey! },
            timeoutMs: 20_000,
        });
        cart.value = emptyCart();
        pending.value = false;
        rememberOrder({
            number: response.data.number,
            trackingToken: response.data.tracking_token,
            establishment: menu.value?.establishment.name ?? '',
        });
        await router.replace({ name: 'tracking', params: { trackingToken: response.data.tracking_token } });
    } catch (e) {
        if (e instanceof NetworkError) {
            failure.value = 'network';
            pending.value = true;
            reconnected.value = false;
        } else if (e instanceof ApiError) {
            if (e.code === 'items_unavailable' || e.code === 'order_invalid') {
                failure.value = 'items';
                violations.value = ((e.problem.context?.items as LineViolation[] | undefined) ?? []).slice();
                cart.value = { ...cart.value, idempotencyKey: null };
            } else if (e.code === 'idempotency_conflict') {
                failure.value = 'conflict';
                cart.value = { ...cart.value, idempotencyKey: null };
            } else if (e.code === 'customer_session_required') {
                failure.value = 'session';
            } else {
                failure.value = 'other';
                failureDetail.value = e.problem.detail ?? e.problem.title;
                cart.value = { ...cart.value, idempotencyKey: null };
            }
        } else {
            failure.value = 'other';
            failureDetail.value = t('errors.unexpected');
        }
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <section class="flex flex-1 flex-col pb-6">
        <RouterLink :to="{ name: 'menu', params: { token } }" class="text-sm text-teal-800 underline"
            >← {{ t('client.cart.continue') }}</RouterLink
        >
        <h1 class="mt-2 text-2xl font-bold">{{ t('client.cart.title') }}</h1>

        <p
            v-if="menu?.mode === 'test'"
            class="mt-3 rounded-xl bg-red-600 p-3 text-center text-sm font-bold text-white"
            data-testid="test-banner"
        >
            {{ t('client.cart.testMode') }}
        </p>

        <p v-if="lines.length === 0" class="mt-8 text-center text-stone-600" data-testid="cart-empty">
            {{ t('client.cart.empty') }}
        </p>

        <template v-else>
            <ul class="mt-4 space-y-3" data-testid="cart-lines">
                <li
                    v-for="(line, index) in lines"
                    :key="line.key"
                    class="rounded-2xl bg-white p-4 shadow-sm ring-1"
                    :class="violationFor(index) ? 'ring-2 ring-red-500' : 'ring-stone-200'"
                    data-testid="cart-line"
                >
                    <div class="flex justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ translated(line.name, locale) }}</p>
                            <p v-if="line.optionNames.length" class="text-sm text-stone-600">
                                {{ line.optionNames.map((n) => translated(n, locale)).join(', ') }}
                            </p>
                            <p v-if="line.note" class="text-sm text-stone-500 italic">« {{ line.note }} »</p>
                        </div>
                        <p class="font-semibold whitespace-nowrap">{{ lineTotal(index) }}</p>
                    </div>
                    <p
                        v-if="violationFor(index)"
                        class="mt-2 text-sm font-semibold text-red-700"
                        data-testid="line-error"
                    >
                        {{ t(`client.reasons.${violationFor(index)!.reason}`) }}
                    </p>
                    <div class="mt-3 flex items-center justify-between">
                        <div class="flex items-center gap-2" role="group" :aria-label="t('client.menu.quantity')">
                            <button
                                type="button"
                                class="min-h-11 min-w-11 rounded-full text-xl ring-1 ring-stone-300"
                                :aria-label="t('client.menu.decrease')"
                                @click="change(line.key, line.quantity - 1)"
                            >
                                −
                            </button>
                            <span class="w-6 text-center font-semibold">{{ line.quantity }}</span>
                            <button
                                type="button"
                                class="min-h-11 min-w-11 rounded-full text-xl ring-1 ring-stone-300"
                                :disabled="line.quantity >= line.maxQuantity"
                                :aria-label="t('client.menu.increase')"
                                @click="change(line.key, line.quantity + 1)"
                            >
                                +
                            </button>
                        </div>
                        <button
                            type="button"
                            class="min-h-11 px-2 text-sm text-red-700 underline"
                            @click="change(line.key, 0)"
                        >
                            {{ t('client.cart.remove') }}
                        </button>
                    </div>
                </li>
            </ul>

            <div class="mt-4 rounded-2xl bg-white p-4 ring-1 ring-stone-200" data-testid="cart-summary">
                <template v-if="quote">
                    <div class="flex justify-between text-sm">
                        <span>{{ t('client.cart.subtotal') }}</span>
                        <span>{{ formatApiMoney(quote.subtotal, locale) }}</span>
                    </div>
                    <div class="flex justify-between text-sm text-stone-600">
                        <span>{{
                            quote.prices_include_tax ? t('client.cart.taxIncluded') : t('client.cart.taxAdded')
                        }}</span>
                        <span data-testid="cart-tax">{{ formatApiMoney(quote.tax_total, locale) }}</span>
                    </div>
                    <div class="mt-1 flex justify-between text-lg font-bold">
                        <span>{{ t('client.cart.total') }}</span>
                        <span data-testid="cart-total">{{ formatApiMoney(quote.total, locale) }}</span>
                    </div>
                    <p class="mt-1 text-xs text-stone-500">{{ t('client.cart.serverHint') }}</p>
                </template>
                <template v-else>
                    <div class="flex justify-between text-lg font-bold">
                        <span>{{ t('client.cart.indicativeTotal') }}</span>
                        <span data-testid="cart-total">{{ total }}</span>
                    </div>
                    <p class="mt-1 text-xs text-stone-500">{{ t('client.cart.indicativeHint') }}</p>
                </template>
            </div>

            <div v-if="ordering" class="mt-4 space-y-3">
                <label class="block">
                    <span class="text-sm font-semibold">
                        {{ t('client.cart.name') }}
                        <span v-if="!ordering.require_customer_name" class="font-normal text-stone-500"
                            >({{ t('common.optional') }})</span
                        >
                    </span>
                    <input
                        v-model="cart.customerName"
                        type="text"
                        maxlength="80"
                        autocomplete="name"
                        :required="ordering.require_customer_name"
                        class="mt-1 min-h-11 w-full rounded-xl px-3 ring-1 ring-stone-300"
                    />
                </label>
                <label class="block">
                    <span class="text-sm font-semibold">
                        {{ t('client.cart.phone') }}
                        <span v-if="!ordering.require_customer_phone" class="font-normal text-stone-500"
                            >({{ t('common.optional') }})</span
                        >
                    </span>
                    <input
                        v-model="cart.customerPhone"
                        type="tel"
                        maxlength="30"
                        autocomplete="tel"
                        :required="ordering.require_customer_phone"
                        class="mt-1 min-h-11 w-full rounded-xl px-3 ring-1 ring-stone-300"
                    />
                    <span class="text-xs text-stone-500">{{ t('client.cart.phoneHint') }}</span>
                </label>
                <label v-if="ordering.allow_notes" class="block">
                    <span class="text-sm font-semibold">
                        {{ t('client.cart.customerNote') }}
                        <span class="font-normal text-stone-500">({{ t('common.optional') }})</span>
                    </span>
                    <textarea
                        v-model="cart.customerNote"
                        maxlength="300"
                        rows="2"
                        class="mt-1 w-full rounded-xl p-3 ring-1 ring-stone-300"
                    />
                </label>
            </div>

            <p
                v-if="pending && !failure"
                class="mt-4 rounded-xl bg-amber-50 p-4 text-amber-900 ring-1 ring-amber-300"
                role="status"
                data-testid="pending-send"
            >
                {{ t('client.offline.pending') }}
            </p>
            <p
                v-if="reconnected"
                class="mt-4 rounded-xl bg-emerald-50 p-4 text-emerald-900 ring-1 ring-emerald-200"
                role="status"
                data-testid="reconnected"
            >
                {{ t('client.offline.resend') }}
            </p>

            <div
                v-if="failure"
                class="mt-4 rounded-xl p-4 ring-1"
                :class="
                    failure === 'network'
                        ? 'bg-amber-50 text-amber-900 ring-amber-300'
                        : 'bg-red-50 text-red-900 ring-red-200'
                "
                role="alert"
                data-testid="order-error"
            >
                <template v-if="failure === 'network'">{{ t('client.cart.notSent') }}</template>
                <template v-else-if="failure === 'items'">{{ t('client.cart.itemsUnavailable') }}</template>
                <template v-else-if="failure === 'conflict'">{{ t('client.cart.conflict') }}</template>
                <template v-else-if="failure === 'session'">{{ t('client.menu.sessionExpired') }}</template>
                <template v-else>{{ failureDetail }}</template>
            </div>

            <p
                v-if="ordering && !canOrder"
                class="mt-4 rounded-xl bg-amber-50 p-4 text-amber-900 ring-1 ring-amber-200"
                data-testid="ordering-unavailable"
            >
                {{
                    ordering.reason === 'table_unavailable'
                        ? t('client.menu.tableUnavailable')
                        : t('client.menu.ordersPaused')
                }}
            </p>

            <button
                type="button"
                class="mt-5 min-h-14 w-full rounded-2xl bg-teal-700 px-4 text-lg font-semibold text-white disabled:opacity-60"
                :disabled="sending || !canOrder || failure === 'session'"
                data-testid="confirm-order"
                @click="confirm"
            >
                {{
                    sending
                        ? t('client.cart.sending')
                        : failure === 'network' || pending
                          ? t('client.cart.retry')
                          : t('client.cart.confirm')
                }}
            </button>
        </template>
    </section>
</template>
