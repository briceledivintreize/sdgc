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
| 5 — Opérations temps réel | **Terminée** : tableau des commandes en direct (accepter, refuser, attente, annulation avec motif, priorité tracée), écrans cuisine et bar (KDS) avec traitement par ligne, attribution des postes, retards signalés, suivi client en direct |
| 6 — Salle et livraison | **Terminée** : écran Service (commandes à servir, table et zone en évidence), affectation et livraison par ligne, signalements, plan de salle en direct, appel serveur et demande d'addition, notifications |
| 7 — Finance | **Terminée** : additions (par commande, par table, partagée), paiements à la caisse sans double comptage, annulation et remboursement motivés, caisse avec écart, rapports définis, tableau de bord réel |
| 8 — PWA et robustesse réseau | **Terminée** : applications client et pro installables, menu et suivi consultables hors ligne, aucune fausse confirmation, renvoi sans doublon ; critères MVP du §21.4 vérifiés |
| 9 — Chat, stocks et analytics (V1.1) | **Terminée** : échange client ↔ personnel sur chaque commande, stocks avec alertes de seuil et inventaires, indicateurs de performance, exports CSV protégés |
| 10 — Edge et synchronisation (V2) | **En cours, étape 1** : kit du prototype réseau prêt (pile Docker « edge », trois stratégies HTTPS, page de diagnostic). L'essai sur place, avec le matériel, reste à faire ; aucune synchronisation avant ses résultats (docs/16) |

Le client scanne le QR Code, commande depuis son téléphone et suit sa commande en direct, ligne par ligne. Le personnel reçoit les commandes sans recharger la page : il les accepte ou les refuse, les met en attente, les annule avec un motif ou les marque urgentes. Chaque poste (cuisine, bar…) ne voit que ses lignes et les marque prêtes. Les retards sont signalés selon les seuils de l'établissement. Un indicateur de connexion est toujours visible ; sans temps réel, les écrans s'actualisent toutes les 15 secondes et le disent (cahier §0.1 r.8). En salle, le serveur voit ce qui est prêt et à quelle table, le sert ligne par ligne (les boissons peuvent partir avant les plats) et signale un article manquant. Le client peut appeler un serveur ou demander l'addition depuis son téléphone. À la caisse, le personnel prépare l'addition, encaisse (espèces, carte, Mobile Money reçu hors application), corrige avec un motif et clôture la caisse avec son écart ; le gérant suit le chiffre d'affaires, l'encaissé et le restant dû. Le paiement en ligne n'est pas disponible. Sans Internet, le menu déjà consulté reste lisible et le panier est conservé, mais aucune commande ne peut être prise : l'application le dit, et le mode hors ligne complet viendra avec un serveur local (Edge, Phase 10). Les limites connues sont listées dans les documents `docs/05` à `docs/12`.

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

Temps réel (facultatif en local) : sans serveur WebSocket (`BROADCAST_CONNECTION=log`), les écrans s'actualisent toutes les 15 secondes et l'indiquent. Pour le temps réel, renseigner les variables `REVERB_*` de `.env` (voir [docs/04](docs/04-variables-et-services.md)), mettre `BROADCAST_CONNECTION=reverb`, puis lancer le serveur Reverb et la tâche des retards :

```powershell
php artisan reverb:start
```

```powershell
php artisan schedule:work
```

| URL | Application |
|---|---|
| http://localhost:8000/pro | Espace professionnel (personnel et gestion) |
| http://localhost:8000/q/{jeton} | Accès client par QR Code |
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

Voir [`compose.yaml`](compose.yaml) et [`Dockerfile`](Dockerfile). Une image applicative unique sert à `app`, `queue`, `scheduler` et `reverb` (temps réel), avec Caddy en reverse proxy HTTPS. Caddy relaie vers Reverb la seule connexion WebSocket des navigateurs (`/app/*`). Les migrations se lancent toujours par une commande explicite :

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
