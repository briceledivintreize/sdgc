#!/usr/bin/env node
/* eslint-disable no-console -- outil en ligne de commande : il affiche ses résultats. */
/*
 * Test de charge « coup de feu » (cahier §18, §22 Phase 11 ; docs/18-tests-de-charge.md).
 *
 * Tout passe par l'API réelle, comme un téléphone et un écran du personnel :
 *  1. mise en place : un gérant s'inscrit, crée un établissement, des tables et leurs QR
 *     Codes, un produit, et ouvre les commandes ;
 *  2. coup de feu : N clients scannent, ouvrent le menu, font calculer leur panier,
 *     commandent puis suivent leur commande, tous en même temps, depuis LA MÊME adresse IP
 *     (comme sur le Wi-Fi d'un établissement) ; pendant ce temps, le tableau des
 *     commandes du personnel se recharge toutes les 2 secondes.
 *
 * Usage : node tests/load/rush.mjs <URL> [clients=30] [rapport.json]
 * À lancer sur une base DÉDIÉE (jamais la production) : le script crée ses données.
 */
import { randomUUID } from 'node:crypto';
import { writeFileSync } from 'node:fs';

const BASE = (process.argv[2] ?? 'http://127.0.0.1:8020').replace(/\/$/, '');
const CUSTOMERS = Number(process.argv[3] ?? 30);
const REPORT = process.argv[4] ?? null;
const TABLES = Math.min(CUSTOMERS, 20);

/** Mesures par étape : durées (ms) et statuts HTTP. */
const metrics = new Map();
function record(step, ms, status) {
    const m = metrics.get(step) ?? { durations: [], statuses: {} };
    m.durations.push(ms);
    m.statuses[status] = (m.statuses[status] ?? 0) + 1;
    metrics.set(step, m);
}

/** Client HTTP minimal avec sa propre boîte à cookies (un téléphone, ou le navigateur du gérant). */
function agent({ stateful }) {
    const jar = new Map();
    const xsrf = () => decodeURIComponent(jar.get('XSRF-TOKEN') ?? '');
    return async function request(step, method, path, body) {
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        // Espace pro (Sanctum SPA) : origine déclarée et jeton CSRF ; un client, lui, n'en a pas besoin.
        if (stateful) Object.assign(headers, { Origin: BASE, Referer: `${BASE}/pro/`, 'X-XSRF-TOKEN': xsrf() });
        if (method === 'POST' && path === '/api/v1/public/orders') headers['Idempotency-Key'] = randomUUID();
        if (jar.size) headers.Cookie = [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
        const started = performance.now();
        const response = await fetch(BASE + path, {
            method,
            headers,
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        const ms = performance.now() - started;
        for (const cookie of response.headers.getSetCookie()) {
            const [pair] = cookie.split(';');
            const index = pair.indexOf('=');
            jar.set(pair.slice(0, index), pair.slice(index + 1));
        }
        const text = await response.text();
        if (step) record(step, ms, response.status);
        let json = null;
        try {
            json = JSON.parse(text);
        } catch {
            // Réponse non JSON (cookie CSRF) : ignorée.
        }
        return { status: response.status, json };
    };
}

function must(result, what) {
    if (result.status >= 300)
        throw new Error(`${what} : HTTP ${result.status} ${JSON.stringify(result.json)?.slice(0, 300)}`);
    return result.json;
}

async function setUp() {
    const staff = agent({ stateful: true });
    await staff(null, 'GET', '/sanctum/csrf-cookie');
    must(
        await staff(null, 'POST', '/api/v1/auth/register', {
            name: 'Gérant Charge',
            identifier: `charge-${Date.now()}@example.com`,
            password: 'motdepasse-charge-solide',
            password_confirmation: 'motdepasse-charge-solide',
        }),
        'inscription',
    );
    const e = must(
        await staff(null, 'POST', '/api/v1/establishments', {
            name: `Charge ${new Date().toISOString()}`,
            type: 'restaurant',
            country: 'TG',
            timezone: 'Africa/Lome',
            currency: 'XOF',
            locale: 'fr',
        }),
        'établissement',
    ).data;
    const at = (p) => `/api/v1/establishments/${e.id}${p}`;
    must(await staff(null, 'POST', at('/tax-rules'), { name: 'TVA', rate: '18', is_default: true }), 'taxe');
    must(await staff(null, 'POST', at('/preparation-stations'), { name: 'Cuisine', station_type: 'kitchen' }), 'poste');
    const category = must(await staff(null, 'POST', at('/categories'), { name: { fr: 'Plats' } }), 'catégorie').data;
    const product = must(
        await staff(null, 'POST', at('/products'), {
            category_id: category.id,
            name: { fr: 'Riz sauce arachide' },
            base_price: '2500',
        }),
        'produit',
    ).data;
    must(
        await staff(null, 'PUT', at(`/products/${product.id}/availability`), { status: 'available' }),
        'disponibilité',
    );
    const area = must(await staff(null, 'POST', at('/areas'), { name: 'Salle' }), 'zone').data;
    const tokens = [];
    for (let i = 1; i <= TABLES; i++) {
        const table = must(
            await staff(null, 'POST', at('/tables'), {
                area_id: area.id,
                display_name: String(i).padStart(2, '0'),
                capacity: 4,
            }),
            'table',
        ).data;
        const qr = must(
            await staff(null, 'POST', at(`/tables/${table.id}/qr-codes`), { kind: 'production' }),
            'QR',
        ).data;
        tokens.push(qr.url.split('/').pop());
    }
    must(await staff(null, 'PUT', at('/order-acceptance'), { status: 'open' }), 'ouverture');
    return { staff, boardPath: at('/orders/board'), tokens, productId: product.id };
}

async function customer(index, { tokens, productId }) {
    const phone = agent({ stateful: false });
    const token = tokens[index % tokens.length];
    must(await phone('1. scan (session)', 'POST', `/api/v1/public/qr/${token}/session`), 'scan');
    must(await phone('2. menu', 'GET', '/api/v1/public/menu'), 'menu');
    const items = [{ product_id: productId, quantity: 1 + (index % 3), option_ids: [] }];
    must(await phone('3. devis du panier', 'POST', '/api/v1/public/orders/quote', { items }), 'devis');
    const order = must(
        await phone('4. envoi de la commande', 'POST', '/api/v1/public/orders', { items }),
        'commande',
    ).data;
    for (let i = 0; i < 3; i++) {
        await new Promise((r) => setTimeout(r, 1000));
        must(await phone('5. suivi', 'GET', `/api/v1/public/orders/${order.tracking_token}`), 'suivi');
    }
}

function percentile(sorted, p) {
    if (!sorted.length) return 0;
    return sorted[Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)];
}

const setup = await setUp();
console.log(`Mise en place : ${setup.tokens.length} tables. Coup de feu : ${CUSTOMERS} clients simultanés…`);

let rushing = true;
const board = (async () => {
    while (rushing) {
        await setup.staff('6. tableau du personnel', 'GET', setup.boardPath);
        await new Promise((r) => setTimeout(r, 2000));
    }
})();
const started = performance.now();
const outcomes = await Promise.allSettled(Array.from({ length: CUSTOMERS }, (_, i) => customer(i, setup)));
const elapsed = (performance.now() - started) / 1000;
rushing = false;
await board;

const failures = outcomes.filter((o) => o.status === 'rejected').map((o) => String(o.reason?.message ?? o.reason));
const rows = [...metrics].map(([step, m]) => {
    const sorted = [...m.durations].sort((a, b) => a - b);
    return {
        step,
        requests: m.durations.length,
        p50_ms: Math.round(percentile(sorted, 50)),
        p95_ms: Math.round(percentile(sorted, 95)),
        max_ms: Math.round(sorted.at(-1) ?? 0),
        statuses: m.statuses,
    };
});

console.table(rows.map((r) => ({ ...r, statuses: JSON.stringify(r.statuses) })));
console.log(`${CUSTOMERS - failures.length}/${CUSTOMERS} parcours complets en ${elapsed.toFixed(1)} s.`);
if (failures.length) console.log('Échecs :', [...new Set(failures)].slice(0, 5));

if (REPORT) {
    writeFileSync(
        REPORT,
        JSON.stringify({ base: BASE, customers: CUSTOMERS, elapsed_s: elapsed, failures, rows }, null, 2),
    );
}
process.exit(failures.length ? 1 : 0);
