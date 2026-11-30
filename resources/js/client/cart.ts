import { ref, watch, type Ref } from 'vue';
import { minorToDecimal, type ApiMoney } from '@shared/money';
import type { MenuProduct, Translations } from './types';

/**
 * Panier du client (R70) : il vit dans le navigateur, par table (clé = QR Code).
 * Les prix qu'il contient sont INDICATIFS, pour l'affichage : le serveur ignore
 * tout prix envoyé et recalcule à la confirmation (§4.4).
 */
export interface CartLine {
    /** Identifie une ligne : même produit + mêmes options + même remarque = même ligne. */
    key: string;
    productId: string;
    name: Translations;
    optionIds: string[];
    optionNames: Translations[];
    /** Prix unitaire indicatif (produit + options), en unité mineure. */
    unitAmount: number;
    currency: string;
    fractionDigits: number;
    quantity: number;
    maxQuantity: number;
    note: string | null;
}

export interface CartState {
    lines: CartLine[];
    /** Clé d'idempotence de la confirmation en cours (R75), conservée entre deux essais. */
    idempotencyKey: string | null;
    customerName: string;
    customerPhone: string;
    customerNote: string;
}

export function emptyCart(): CartState {
    return { lines: [], idempotencyKey: null, customerName: '', customerPhone: '', customerNote: '' };
}

export function lineKey(productId: string, optionIds: string[], note: string | null): string {
    return [productId, [...optionIds].sort().join(','), note ?? ''].join('|');
}

/** Prix unitaire indicatif : prix du produit + suppléments des options choisies. */
export function unitAmountFor(product: MenuProduct, optionIds: string[]): number {
    const deltas = product.option_groups
        .flatMap((g) => g.options)
        .filter((o) => optionIds.includes(o.id))
        .reduce((sum, o) => sum + o.price_delta.amount, 0);
    return product.price.amount + deltas;
}

export function addToCart(
    state: CartState,
    product: MenuProduct,
    optionIds: string[],
    quantity: number,
    note: string | null,
    fractionDigits: number,
): CartState {
    const key = lineKey(product.id, optionIds, note);
    const existing = state.lines.find((l) => l.key === key);
    // Toute modification du panier ouvre une nouvelle confirmation : nouvelle clé.
    const next: CartState = { ...state, idempotencyKey: null };

    if (existing) {
        next.lines = state.lines.map((l) =>
            l.key === key ? { ...l, quantity: Math.min(l.quantity + quantity, l.maxQuantity) } : l,
        );
        return next;
    }

    const options = product.option_groups.flatMap((g) => g.options).filter((o) => optionIds.includes(o.id));
    next.lines = [
        ...state.lines,
        {
            key,
            productId: product.id,
            name: product.name,
            optionIds: [...optionIds],
            optionNames: options.map((o) => o.name),
            unitAmount: unitAmountFor(product, optionIds),
            currency: product.price.currency,
            fractionDigits,
            quantity: Math.min(quantity, product.max_quantity),
            maxQuantity: product.max_quantity,
            note,
        },
    ];
    return next;
}

export function setQuantity(state: CartState, key: string, quantity: number): CartState {
    const lines =
        quantity <= 0
            ? state.lines.filter((l) => l.key !== key)
            : state.lines.map((l) => (l.key === key ? { ...l, quantity: Math.min(quantity, l.maxQuantity) } : l));
    return { ...state, lines, idempotencyKey: null };
}

export function cartCount(state: CartState): number {
    return state.lines.reduce((sum, l) => sum + l.quantity, 0);
}

/** Total indicatif, en unité mineure (affichage seulement). */
export function cartTotalAmount(state: CartState): number {
    return state.lines.reduce((sum, l) => sum + l.unitAmount * l.quantity, 0);
}

/** Corps de POST /public/orders : aucun prix n'est envoyé. */
export function toOrderPayload(state: CartState): Record<string, unknown> {
    return {
        items: state.lines.map((l) => ({
            product_id: l.productId,
            quantity: l.quantity,
            option_ids: l.optionIds,
            ...(l.note ? { note: l.note } : {}),
        })),
        customer_name: state.customerName.trim() || null,
        customer_phone: state.customerPhone.trim() || null,
        customer_note: state.customerNote.trim() || null,
    };
}

/** Choix valides pour un produit (miroir de R72, pour guider le client ; le serveur tranche). */
export function optionsAreValid(product: MenuProduct, optionIds: string[]): boolean {
    return product.option_groups.every((g) => {
        const chosen = g.options.filter((o) => optionIds.includes(o.id));
        const min = g.is_required ? Math.max(1, g.min_selections) : g.min_selections;
        return chosen.length >= min && chosen.length <= g.max_selections && chosen.every((o) => o.available);
    });
}

/** Montant indicatif au format de l'API, pour l'afficher comme les montants du serveur. */
export function indicativeMoney(amount: number, currency: string, fractionDigits: number): ApiMoney {
    return { amount, currency, decimal: minorToDecimal(amount, fractionDigits) };
}

const STORAGE_PREFIX = 'sgdc.cart.';

/** Panier persistant (localStorage) pour une table, résistant aux rechargements et coupures. */
export function usePersistentCart(tableKey: string): Ref<CartState> {
    const storageKey = STORAGE_PREFIX + tableKey;
    const state = ref<CartState>(load(storageKey));
    watch(state, (value) => save(storageKey, value), { deep: true });
    return state;
}

function load(storageKey: string): CartState {
    try {
        const raw = localStorage.getItem(storageKey);
        if (!raw) return emptyCart();
        const parsed = JSON.parse(raw) as Partial<CartState>;
        return { ...emptyCart(), ...parsed, lines: Array.isArray(parsed.lines) ? parsed.lines : [] };
    } catch {
        return emptyCart();
    }
}

function save(storageKey: string, value: CartState): void {
    try {
        localStorage.setItem(storageKey, JSON.stringify(value));
    } catch {
        // Stockage plein ou désactivé : le panier reste en mémoire pour cette visite.
    }
}
