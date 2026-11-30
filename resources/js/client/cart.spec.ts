import { describe, expect, it } from 'vitest';
import {
    addToCart,
    cartCount,
    cartTotalAmount,
    emptyCart,
    indicativeMoney,
    optionsAreValid,
    setQuantity,
    toOrderPayload,
} from './cart';
import type { MenuProduct } from './types';

const money = (amount: number) => ({ amount, currency: 'XAF', decimal: String(amount) });

const poulet: MenuProduct = {
    id: 'p1',
    category_id: 'c1',
    name: { fr: 'Poulet DG' },
    description: null,
    image: null,
    price: money(6500),
    availability_status: 'available',
    max_quantity: 5,
    allergens: null,
    tags: null,
    available: true,
    unavailable_reason: null,
    option_groups: [
        {
            id: 'g1',
            name: { fr: 'Accompagnement' },
            selection_type: 'single',
            is_required: true,
            min_selections: 1,
            max_selections: 1,
            options: [
                { id: 'o1', name: { fr: 'Plantain' }, price_delta: money(0), available: true },
                { id: 'o2', name: { fr: 'Frites' }, price_delta: money(500), available: true },
            ],
        },
        {
            id: 'g2',
            name: { fr: 'Suppléments' },
            selection_type: 'multiple',
            is_required: false,
            min_selections: 0,
            max_selections: 2,
            options: [
                { id: 'o3', name: { fr: 'Fromage' }, price_delta: money(300), available: true },
                { id: 'o4', name: { fr: 'Œuf' }, price_delta: money(250), available: false },
            ],
        },
    ],
};

describe('panier (R70)', () => {
    it('regroupe les lignes identiques et calcule un total indicatif en entiers', () => {
        let cart = addToCart(emptyCart(), poulet, ['o2', 'o3'], 2, null, 0);
        cart = addToCart(cart, poulet, ['o3', 'o2'], 1, null, 0);
        cart = addToCart(cart, poulet, ['o1'], 1, 'Sans piment', 0);

        expect(cart.lines).toHaveLength(2);
        expect(cart.lines[0]!.quantity).toBe(3);
        expect(cart.lines[0]!.unitAmount).toBe(7300);
        expect(cartCount(cart)).toBe(4);
        expect(cartTotalAmount(cart)).toBe(7300 * 3 + 6500);
    });

    it('plafonne la quantité au maximum du produit et retire une ligne à zéro', () => {
        let cart = addToCart(emptyCart(), poulet, ['o1'], 9, null, 0);
        expect(cart.lines[0]!.quantity).toBe(5);

        cart = setQuantity(cart, cart.lines[0]!.key, 0);
        expect(cart.lines).toHaveLength(0);
    });

    it('renouvelle la clé d’idempotence dès que le panier change (R75)', () => {
        const cart = { ...addToCart(emptyCart(), poulet, ['o1'], 1, null, 0), idempotencyKey: 'k1' };
        expect(setQuantity(cart, cart.lines[0]!.key, 2).idempotencyKey).toBeNull();
        expect(addToCart(cart, poulet, ['o2'], 1, null, 0).idempotencyKey).toBeNull();
    });

    it('n’envoie aucun prix au serveur (§4.4)', () => {
        const cart = { ...addToCart(emptyCart(), poulet, ['o2'], 2, 'Bien cuit', 0), customerName: ' Awa ' };
        const payload = toOrderPayload(cart);

        expect(payload).toEqual({
            items: [{ product_id: 'p1', quantity: 2, option_ids: ['o2'], note: 'Bien cuit' }],
            customer_name: 'Awa',
            customer_phone: null,
            customer_note: null,
        });
        expect(JSON.stringify(payload)).not.toContain('7000');
    });

    it('guide le client sur les choix d’options (miroir de R72)', () => {
        expect(optionsAreValid(poulet, [])).toBe(false);
        expect(optionsAreValid(poulet, ['o1', 'o2'])).toBe(false);
        expect(optionsAreValid(poulet, ['o1', 'o4'])).toBe(false);
        expect(optionsAreValid(poulet, ['o1', 'o3'])).toBe(true);
    });

    it('présente un montant indicatif au format de l’API', () => {
        expect(indicativeMoney(1250, 'EUR', 2)).toEqual({ amount: 1250, currency: 'EUR', decimal: '12.50' });
    });
});
