# SGDC — Plateforme de commande QR et de gestion des établissements

SaaS multi-établissements. Le client scanne le QR Code de sa table, commande depuis son téléphone et suit sa commande. Le personnel reçoit les commandes sur le bon poste, prépare, livre et encaisse. Le gérant pilote.

- **Référence fonctionnelle et technique** : [`cahier_conception_plateforme_commande_qr_gestion_etablissements.md`](cahier_conception_plateforme_commande_qr_gestion_etablissements.md). En cas de doute, le cahier fait foi.
- **Documentation** : [`docs/`](docs/README.md) — cadrage (Phase 0), rôles et permissions (Phase 1), contrat d'API OpenAPI.

## État d'avancement

| Phase | Statut |
|---|---|
| 0 — Audit et fondations | **Terminée** : socle technique en place, CI au vert (backend, frontend, E2E, image Docker) |
| 1 — Identité et multi-tenancy | **Terminée** : comptes du personnel, établissements, équipe, rôles et permissions, invitations, journal d'audit, isolation entre établissements |
| 2 — Espaces, tables et QR Codes | **Terminée** : zones, tables, sessions de table, QR Codes (production et test, rotation, révocation, SVG/PNG, planche PDF), accès client par QR |
| 3 — Catalogue | **Terminée** : catégories, produits, options et suppléments, disponibilités (horaires, zones, épuisé), postes de préparation, taxes (TTC/HT), photos optimisées |
| 4 — Commandes | **Terminée** : menu public, panier, devis et confirmation calculés par le serveur, idempotence (double envoi → une seule commande), numérotation par journée, suivi de commande, liste du personnel |
| 5 — Opérations temps réel | À venir |

Le client scanne le QR Code, consulte le menu, compose son panier et commande depuis son téléphone, puis suit sa commande. Le personnel ouvre ou suspend la prise de commandes et voit les commandes du jour. Les actions sur les commandes (accepter, préparer, servir) et le temps réel arrivent en Phase 5. D'ici là, les commandes restent « reçues » et les écrans s'actualisent toutes les 15 secondes, ce qui est indiqué à l'écran (cahier §0.1 r.8). Les limites connues sont listées dans les documents `docs/05` à `docs/08`.

## Stack

Laravel 13 (PHP 8.4) · PostgreSQL 18 · Vue 3.5 + TypeScript · Tailwind CSS 4 · Vite 8 · Pest 5 · Vitest · Playwright · Docker (production).

## Installation (poste Windows, option A « native »)

Prérequis :
- PHP 8.4 avec `pdo_pgsql`, `pgsql`, `intl`, `gd`, `zip`, `bcmath` ;
- Composer 2 ;
- Node.js 24 ;
- PostgreSQL 18.

```powershell
composer install
npm ci
Copy-Item .env.example .env
php artisan key:generate
```

Dans `.env`, renseigner :
- `DB_PASSWORD` ;
- `APP_NODE_ID`, avec un UUID qu'on peut générer par `php -r "require 'vendor/autoload.php'; echo Illuminate\Support\Str::uuid7();"`.

Créer ensuite les bases `sgdc` (développement), `sgdc_testing` (tests PHP) et `sgdc_e2e` (tests de bout en bout, recréée à chaque lancement), avec pour propriétaire le rôle `sgdc`, puis :

```powershell
php artisan migrate
```

### Lancer l'application

```powershell
php artisan dev
```

Cette commande lance le serveur PHP, les files et Vite. Ou, séparément :

```powershell
php artisan serve
```

```powershell
npm run dev
```

| URL | Application |
|---|---|
| http://localhost:8000/pro | Espace professionnel (personnel et gestion) |
| http://localhost:8000/q/{jeton} | Accès client par QR Code (résolution du jeton : Phase 2) |
| http://localhost:8000/api/v1/system/status | État de l'API |
| http://localhost:8000/up | Sonde de santé |

## Qualité et tests

| Commande | Rôle |
|---|---|
| `vendor/bin/pest` | Tests PHP : unitaires, architecture, intégration sur PostgreSQL |
| `composer lint` / `composer format` | Style PHP (Pint) |
| `composer analyse` | Analyse statique (Larastan, niveau 8) |
| `npm test` | Tests frontend (Vitest) |
| `npm run lint` · `npm run format:check` · `npm run typecheck` | ESLint, Prettier, vue-tsc |
| `npm run build` · `npm run test:e2e` | Build, puis tests de bout en bout (Playwright, mobile + tablette) |

Avant les tests de bout en bout, installer Chromium une fois : `npx playwright install chromium`.

## Production (Docker)

Voir [`compose.yaml`](compose.yaml) et [`Dockerfile`](Dockerfile). Une image applicative unique sert à `app`, `queue` et `scheduler`, avec Caddy en reverse proxy HTTPS. Les migrations se lancent toujours par une commande explicite :

```powershell
docker compose run --rm app php artisan migrate --force
```

## Structure

```
app/Modules/      modules métier (créés phase par phase, voir app/Modules/README.md)
app/Support/      code partagé sans logique métier (Money, erreurs RFC 9457)
resources/js/     client/ (bundle client) · pro/ (bundle personnel) · shared/
tests/            Unit · Architecture · Feature · e2e
docs/             cadrage et documentation
```
