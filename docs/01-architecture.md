# 01 — Proposition d'architecture

> Phase 0 — livrable 2/5 (cahier §0.2, §13, §14, §15, §24) · 29/11/2026
> Ce document applique les décisions du cahier. Lorsqu'il précise ou complète le cahier, c'est signalé par **[Précision]**. Les écarts de schéma sont regroupés au §12.

## 1. Principes directeurs

1. **Monolithe modulaire** (§13.1, §24) : une seule application Laravel, une seule base PostgreSQL et des transactions ACID sur commandes et paiements. Pas de microservices.
2. **Un seul code pour le Cloud et l'Edge** **[Précision]** : la même image applicative tourne dans le Cloud (`APP_NODE_ROLE=cloud`) et, en Phase 10, sur le serveur local (`APP_NODE_ROLE=edge`). Pas de second backend à maintenir.
3. **Le serveur fait autorité** (§4.4, §7.2, §15.1) : prix, totaux, transitions d'état et permissions sont calculés ou validés côté serveur, toujours.
4. **Une écriture métier = une transaction** comprenant la mise à jour, l'historique de statut, le journal d'audit et l'événement métier. Les diffusions temps réel partent **après** le commit.
5. **L'écran fait foi, pas la notification** (§8.1) : les événements temps réel signalent un changement, l'API renvoie l'état réel. Après une reconnexion, on recharge depuis l'API.
6. **Honnêteté** (§0.1 règle 8, §12.2) : aucune confirmation sans persistance serveur. Toute fonction indisponible est affichée comme telle.

## 2. Vue d'ensemble

```mermaid
flowchart LR
  subgraph Navigateurs
    C[Client mobile<br/>PWA « client »]
    S[Personnel tablette/desktop<br/>PWA « pro »]
  end
  subgraph Application Laravel 13
    API[/api/v1 — contrôleurs + actions métier/]
    WEB["Routes web : /q/:token, /pro/*"]
    MOD[18 modules métier]
    Q[Workers de files]
    SCH[Scheduler : retards, purges]
  end
  RV[(Reverb WebSocket)]
  PG[(PostgreSQL 18)]
  RD[(Redis : files, cache, verrous)]
  ST[(Stockage média S3 / local)]
  C -- HTTPS --> WEB & API
  S -- HTTPS --> WEB & API
  C & S -- WSS --> RV
  API --> MOD --> PG
  MOD --> RD
  MOD --> ST
  MOD -- événements après commit --> RV
  Q --> PG
  SCH --> Q
```

### Surfaces frontend (§16)

Deux applications Vue 3 + TypeScript, bâties par un même projet Vite avec deux points d'entrée :

| Bundle | URL | Public | Priorité |
|---|---|---|---|
| `client` | `/q/{token}`, `/o/{trackingToken}` | Clients finaux, sans compte | Mobile d'abord, **bundle minimal**, réseau faible, PWA |
| `pro` | `/pro/*` | Personnel (opérations + gestion) et administrateurs plateforme | Tablette d'abord pour les opérations (KDS, salle, caisse), desktop d'abord pour la gestion |

**[Précision]** Le bundle client n'embarque **aucun** code des interfaces internes (§0.1 règle 12). La séparation est physique (deux builds), pas seulement une question de routes masquées.

L'administration SaaS (§11.3) vit dans `pro` sous `/pro/platform/*`. Elle est protégée par des permissions de portée plateforme et tous ses accès sont audités.

Tout est servi sur **un seul domaine**, ce qui permet l'authentification Sanctum par cookie avec protection CSRF et une politique de cookies `SameSite=Lax`.

## 3. Organisation du code backend

```
app/
  Modules/
    IdentityAccess/        # utilisateurs, authentification, rôles, permissions, invitations
    Tenancy/               # organisations, contexte tenant, scopes
    Establishments/        # établissements, paramètres (§19)
    FloorManagement/       # zones, tables, sessions de table
    QrAccess/              # jetons QR, résolution publique, sessions client
    Catalog/               # catégories, produits, options, disponibilités, postes
    PricingTaxes/          # règles fiscales, frais, calcul des totaux
    Ordering/              # commandes, lignes, numérotation, idempotence, machine à états
    KitchenBar/            # tickets de préparation, KDS
    Delivery/              # affectations, livraison, demandes de service
    Messaging/             # notifications, conversations (V1.1)
    Billing/               # additions, paiements, remboursements
    CashRegister/          # sessions de caisse, mouvements
    Inventory/             # stock (phase ultérieure)
    Analytics/             # indicateurs, rapports
    Subscriptions/         # plans, abonnements, quotas, fonctionnalités
    EdgeSync/              # nœuds Edge, synchronisation (Phase 10)
    AuditSecurity/         # journal d'audit, rate limiting, politiques transverses
  Support/                 # Money, Currency, enums partagés, utilitaires sans logique métier
```

Chaque module suit la même structure interne :

```
Modules/Ordering/
  Models/            # Eloquent, privés au module
  Actions/           # cas d'usage : SubmitOrder, AcceptOrder… (1 classe = 1 intention métier)
  States/            # enums d'état + table de transitions autorisées
  Policies/          # autorisations Laravel
  Http/Controllers|Requests|Resources/
  Events/            # événements métier (OrderSubmitted…)
  Contracts/         # interface publique exposée aux autres modules
  Providers/OrderingServiceProvider.php
```

**Règles de dépendance** (§13.3 : « pas d'accès direct aux tables d'un autre module ») :
- Un module n'utilise **que** les `Contracts/`, `Events/` et DTO d'un autre module, jamais ses `Models/`.
- Ces règles sont vérifiées automatiquement par des **tests d'architecture Pest** (`arch()`), exécutés en CI.
- Les migrations sont centralisées dans `database/migrations`, préfixées par module (ex. `2026_12_01_000100_ordering_create_orders_table.php`). La liste des tables par module figure au §12.

Les contrôleurs restent minces : ils valident la requête (FormRequest), délèguent à une Action et renvoient une Resource. La logique métier vit dans les Actions et les objets de domaine.

## 4. Multi-tenancy (§2.1, §13.4)

- **Base partagée, isolation logique stricte.**
- Toutes les tables métier portent `organization_id` et/ou `establishment_id`. **[Précision]** Les tables enfants aussi (lignes de commande, tickets, paiements…) : c'est la condition d'un filtrage et d'une indexation directs.
- **Intégrité au niveau base [Précision]** : contraintes uniques `(establishment_id, id)` sur les tables parentes et **clés étrangères composites** `(establishment_id, order_id) → orders(establishment_id, id)`. Une ligne ne peut donc jamais pointer vers une commande d'un autre établissement, même en cas de bug applicatif.
- **Contexte tenant** : les routes internes sont préfixées `/api/v1/establishments/{establishment}/…`. Un middleware vérifie l'appartenance active de l'utilisateur à l'établissement, puis fixe le contexte.
- **Scope global obligatoire** : les modèles tenant utilisent le trait `BelongsToEstablishment`. Une requête sans contexte **lève une exception** au lieu de tout renvoyer. Seul l'administrateur plateforme a un contournement explicite, et il est audité.
- **Politiques** : chaque action passe par une Policy qui vérifie la permission **dans la portée** de l'établissement concerné.
- **Tests d'isolation systématiques** : chaque endpoint a un test « employé de l'établissement A → ressource de B → 404 ». On répond 404 plutôt que 403 pour ne pas révéler l'existence de la ressource.
- **Identifiants** : UUIDv7, générés par l'application (trait `HasUuids`). Ils sont ordonnés dans le temps (bons pour les index) et générables hors ligne, donc prêts pour l'Edge (§12.4). Aucun identifiant séquentiel n'est exposé publiquement.
- **Option ultérieure** : Row Level Security PostgreSQL en défense en profondeur, à évaluer en Phase 11. Hors MVP (§13.4).

## 5. Identité, rôles et permissions (§11.2)

- **Personnel** : connexion par e-mail **ou** téléphone + mot de passe (au moins un des deux, garanti par une contrainte CHECK). Mots de passe hachés en Argon2id ou bcrypt (§17). Sessions Sanctum SPA. Limitation des tentatives.
- **Permissions granulaires** sous forme de clés stables, par exemple `orders.view`, `orders.accept`, `orders.cancel_after_accept`, `kds.operate`, `delivery.assign`, `delivery.confirm`, `catalog.manage`, `products.toggle_availability`, `tables.manage`, `qr.manage`, `payments.record`, `cash.open_close`, `reports.view`, `team.manage`, `settings.manage`, `audit.view`.
- **Rôles** = ensembles de permissions. Les 10 rôles du §11.2 sont fournis comme **rôles système** non supprimables. Un établissement peut créer des rôles personnalisés.
- **Portée** : `user_roles(user_id, role_id, organization_id, establishment_id NULL)`. Un rôle de portée organisation (Owner) couvre tous ses établissements. Un rôle de portée établissement n'en couvre qu'un. On peut cumuler plusieurs rôles. Aucun droit n'est implicite sur un autre établissement (§11.2).
- **Implémentation maison légère** sur Gates/Policies Laravel, plutôt qu'un paquet tiers, car nous avons besoin de deux portées (organisation et établissement). Les permissions sont mises en cache par utilisateur et par établissement, avec invalidation à chaque changement de rôle.
- **Filtrage par poste** : un utilisateur « Cuisine » ne voit que les postes de type cuisine qui lui sont attribués. Ce filtrage s'applique dans l'API comme dans les canaux WebSocket.
- **Invitations** (livrable de la Phase 1) : lien d'invitation à usage unique et expirant, dont seul le hash est stocké. Envoi par e-mail. Le lien peut aussi être copié pour être transmis manuellement, car l'envoi par SMS ou WhatsApp n'est pas dans le MVP (§8.1).

## 6. Accès client par QR Code (§4.1, §4.5, §5.4)

| Élément | Conception |
|---|---|
| Jeton QR | 32 octets aléatoires (CSPRNG) encodés en base64url, dans l'URL `/q/{token}`. Stockage : **hash SHA-256** uniquement (`public_token_hash`, index unique), ce qui permet une recherche directe sans exposer le jeton |
| Rotation | La régénération crée une nouvelle version et révoque l'ancienne. Les commandes passées restent liées à la **table**, pas au jeton, donc rien ne casse (§4.1) |
| Test / production | Colonne `kind` (`test` \| `production`). Un QR de test crée des commandes marquées `is_test`, exclues des rapports |
| Résolution | `GET /api/v1/public/qr/{token}` renvoie l'établissement, la zone, la table, le menu actif, la langue et l'état « commandes acceptées ». QR révoqué ou table hors service → message clair, aucune commande possible |
| Session client | À la première résolution, création d'une `customer_session` (jeton aléatoire, hash en base, **cookie httpOnly, Secure, SameSite=Lax**, expiration configurable). Elle est rattachée à la `table_session` ouverte, ou en ouvre une selon les règles du §5.3 |
| Indépendance | Chaque navigateur a sa propre session client et son propre panier. Deux clients à la même table ne s'écrasent jamais (scénario 2) |
| Suivi | Chaque commande a un `tracking_token` distinct (hash en base) : `/o/{trackingToken}`. La page reste consultable si l'onglet est fermé puis rouvert |
| Preuve de table | Le numéro de table envoyé par le navigateur n'est **jamais** lu : la table provient de la session client, résolue côté serveur (§4.1) |
| Anti-abus | Rate limiting par IP et par session client sur la création de commandes, les messages et les demandes d'assistance |

## 7. Cœur commande (§4.3, §4.4, §7)

### 7.1 Soumission d'une commande — `SubmitOrder`

Dans **une seule transaction** :
1. Vérifier l'en-tête `Idempotency-Key`, un UUID généré par le client **à l'ouverture de la confirmation** et réutilisé à chaque nouvelle tentative. Une clé déjà vue avec le même contenu renvoie la commande existante. La même clé avec un contenu différent renvoie 409 (scénario 7).
2. Verrouiller la session de table et vérifier : établissement ouvert aux commandes, table active, jeton QR valide.
3. Recharger chaque produit et chaque option **depuis la base**, et valider : disponibilité (y compris par horaire et par zone), contraintes des groupes d'options (obligatoire, min/max, unique/multiple), quantités maximales.
4. Recalculer les prix unitaires, sous-totaux, taxes, frais et total via le module `PricingTaxes`. Le prix éventuellement envoyé par le client est ignoré.
5. Écrire `orders` et `order_items` avec des **copies figées** (nom, prix unitaire, options avec libellés et suppléments, poste de préparation).
6. Attribuer le numéro de commande (§7.3 ci-dessous), écrire `order_status_history`, `audit_logs` et l'événement métier.
7. Commit, **puis** diffusion de `OrderSubmitted`.

Si un produit est devenu indisponible, la réponse 422 détaille les lignes concernées. Le panier est conservé et le client peut corriger (scénario 6).

### 7.2 Machines à états

Chaque entité a un enum et une **table de transitions autorisées** en code. Une transition se fait toujours via une Action, qui vérifie la permission, l'état courant (sous verrou `SELECT … FOR UPDATE`) et un motif si nécessaire.

```mermaid
stateDiagram-v2
  [*] --> SUBMITTED
  SUBMITTED --> ACCEPTED
  SUBMITTED --> REJECTED: motif obligatoire
  ACCEPTED --> IN_PREPARATION
  IN_PREPARATION --> PARTIALLY_READY
  IN_PREPARATION --> READY
  PARTIALLY_READY --> READY
  READY --> OUT_FOR_DELIVERY
  PARTIALLY_READY --> PARTIALLY_DELIVERED
  OUT_FOR_DELIVERY --> PARTIALLY_DELIVERED
  OUT_FOR_DELIVERY --> DELIVERED
  PARTIALLY_DELIVERED --> DELIVERED
  DELIVERED --> CLOSED
  ACCEPTED --> ON_HOLD
  IN_PREPARATION --> ON_HOLD
  ON_HOLD --> IN_PREPARATION
  ACCEPTED --> CANCELLED: motif + auteur + heure
  IN_PREPARATION --> CANCELLED: motif + auteur + heure
```

- `DRAFT` (§7.1) n'existe que **côté client** (panier). Une commande n'existe en base qu'à partir de `SUBMITTED`, ce qui évite les commandes fantômes (§25.2).
- **Statut des lignes** : `PENDING → IN_PREPARATION → READY → DELIVERED`, plus `CANCELLED`. Ce sont les lignes qui avancent au KDS et à la livraison.
- **Statut global dérivé des lignes [Précision]**, après acceptation, en ignorant les lignes annulées :
  - toutes livrées → `DELIVERED` ; certaines livrées → `PARTIALLY_DELIVERED` ;
  - sinon, toutes prêtes → `READY` ; certaines prêtes → `PARTIALLY_READY` (scénario 4) ;
  - sinon, au moins une en préparation → `IN_PREPARATION`.
  - Les états `ACCEPTED`, `REJECTED`, `ON_HOLD`, `CANCELLED` et `CLOSED` sont, eux, des actions explicites.
- `OUT_FOR_DELIVERY` : le serveur a confirmé la prise en charge (§7.5).
- `DELIVERED` : **uniquement** sur confirmation du serveur (§7.2), jamais parce que la cuisine a marqué la commande prête.
- **[Précision Phase 5]** Transitions complétées (docs/09 R88, R89, R95) : `accepted → partially_ready | ready` (une ligne peut être prête sans avoir été commencée), annulation possible depuis `partially_ready` et `ready`, reprise d'une mise en attente vers `accepted` si rien n'a commencé.
- **[Précision Phase 5]** Les tickets de préparation appartiennent au module `Ordering` (§14.4), pour qu'une action modifie commande, lignes et tickets dans une seule transaction. Le module `KitchenBar` porte l'attribution du personnel aux postes et la règle d'accès.
- **[Précision Phase 6]** Pour la même raison, les affectations de livraison et les signalements appartiennent aussi à `Ordering` : le module `Delivery` prévu au §13.3 n'est pas créé à part. Les demandes des clients (`service_requests`) appartiennent à `FloorManagement`, et les notifications au module `Messaging`. Transition ajoutée : `ready → partially_delivered | delivered`, car la prise en charge reste facultative (docs/10 R113).
- `CLOSED` **[Précision, à valider]** : commande livrée **et** solde nul, ou bien clôture de la session de table. La fermeture financière reste un processus distinct (§7.2, §9.1).
- **Le statut de paiement est indépendant** : il est porté par l'addition (`unpaid` / `partially_paid` / `paid`) et exposé sur la commande en lecture.
- **Modification après soumission** (§7.2) : jamais en place. Elle se fait par une action historisée (annulation de ligne avec motif, ou ajout via une nouvelle commande).
- **Acceptation** : manuelle par défaut. L'acceptation automatique est un paramètre de l'établissement (§19).

### 7.3 Numérotation

- Numéro lisible, **unique par établissement et par journée d'exploitation** : `(establishment_id, business_date, order_number)`.
- **[Précision]** La journée d'exploitation a une heure de bascule configurable, par exemple 05:00 pour une boîte de nuit. Une commande passée à 02:00 appartient ainsi à la soirée de la veille, dans les numéros comme dans les rapports.
- Attribution atomique : `INSERT … ON CONFLICT DO UPDATE SET last_value = last_value + 1 RETURNING` sur `order_number_counters`.
- Pour l'Edge (Phase 10), les numéros reçoivent un préfixe de nœud afin d'éviter toute collision hors ligne.

### 7.4 Routage vers les postes (§6.3)

- À l'acceptation, les lignes sont regroupées par `preparation_station_id`, ce qui produit un `preparation_ticket` par poste. La commande client reste **une seule** commande (scénario 3).
- Le KDS manipule des tickets et des lignes, d'où des routes complémentaires à celles du §15.2 :
  - `POST /preparation-tickets/{id}/start`
  - `POST /preparation-tickets/{id}/ready`
  - `POST /order-items/{id}/ready` (traitement partiel)
- Produit sans poste configuré → poste par défaut de l'établissement. La configuration est validée à la publication du menu.

### 7.5 Retards (§7.6)

- MVP : temps écoulé depuis `submitted_at`, avec des seuils configurables (avertissement / retard).
- Une tâche planifiée passe chaque minute et émet `OrderLate` **une seule fois** par seuil (colonnes `late_warned_at` et `late_alerted_at`). Couvre le scénario 18.
- Aucun délai précis n'est annoncé au client sans estimation fiable : il voit « En préparation », ou « environ X min (estimation) » si l'établissement l'a activé.

## 8. Argent, taxes et finance (§9)

- **Montants en entiers** (`bigint`, unité mineure de la devise), jamais de flottants. Le type `Money(amount, currency)` vit dans `Support/`. Le nombre de décimales vient d'ISO 4217 (XAF et XOF : 0 ; EUR : 2).
- **Taxes** : chaque règle fiscale indique si les prix sont **TTC (taxes incluses) ou HT**. L'arrondi se fait par ligne puis en somme, selon une politique documentée et testée. Les taux par pays sont des **données administrables**, pas du code (§25.13).
- **Séparation stricte** (§9.1) : commande ≠ addition ≠ paiement ≠ mouvement de caisse ≠ remboursement ≠ remise ≠ taxe.
- **Addition** :
  - mode « par commande » : une addition par commande ;
  - mode « regroupée par table » : une addition par session, avec une table de liaison `invoice_orders` ;
  - mode « partagée » : une addition et plusieurs paiements partiels, chacun avec un libellé de payeur facultatif.
- **Paiement** :
  - champs : `idempotency_key` unique par établissement (scénario 14), montant, mode, référence, encaisseur, date ;
  - état `confirmed` ou `voided`. Un paiement **n'est jamais supprimé** : on l'annule ou on le rembourse, avec motif et audit (§9.4) ;
  - la somme des paiements confirmés ne peut pas dépasser le solde dû. Elle est contrôlée sous verrou ; le pourboire est un champ séparé.
- **Caisse** :
  - une seule session de caisse ouverte par caisse et par établissement ;
  - un paiement en espèces génère un `cash_movement` ;
  - à la clôture, le système calcule le montant attendu (fond + entrées − sorties) et enregistre l'écart (scénario 15).
- **[Précision Phase 7]** Voir docs/11-finance.md : un paiement ne dépasse jamais le solde, et la monnaie rendue en espèces n'est pas enregistrée. Une addition réglée est figée ; une commande servie **et** payée passe `closed`. Les indicateurs sont définis en R144 (écart E10).
- **Paiement en ligne / Mobile Money** : hors MVP. Le module `Billing` expose une interface `PaymentProvider`. Aucun fournisseur n'est simulé (§0.1 règle 8, §9.2).

## 9. Temps réel (§7.4, §8, §15.3)

- **Laravel Reverb**. Côté navigateur, `pusher-js` (protocole de Reverb), chargé à la demande. **[Précision Phase 5]** `laravel-echo` n'apporte rien ici : les événements portent leur nom du §15.3 et l'autorisation passe par l'API. Voir docs/09.
- **Canaux privés autorisés** (§15.3) :

| Canal | Qui peut écouter |
|---|---|
| `private-establishment.{id}.orders` | Personnel ayant `orders.view` sur cet établissement |
| `private-establishment.{id}.station.{stationId}` | Personnel attribué à ce poste |
| `private-establishment.{id}.floor` | Salle : commandes prêtes, demandes de service |
| `private-tracking.{commandeId}` | **[Précision Phase 5]** Le détenteur du jeton de suivi de la commande : la page de suivi est le canal principal du client (§8.2), et un lien de suivi ouvert sur un autre appareil fonctionne aussi |

- **Contenu minimal** : l'événement transporte l'identifiant, le nouveau statut et un **numéro de version** de la commande. Le client recharge le détail par l'API s'il lui manque une version.
- **Reconnexion** : resynchronisation complète par l'API. Un indicateur « En ligne / Reconnexion… / Hors ligne — dernières données à HH:MM » est toujours visible (§7.4).
- **Repli** : si le WebSocket ne fonctionne pas, la page de suivi client interroge l'API à intervalle léger (§8.2).
- **Sons** : configurables par poste, avec déverrouillage audio au premier geste de l'utilisateur, car les navigateurs bloquent la lecture automatique.

## 10. Événements, historique et audit

- `order_status_history` : chaque transition, avec auteur, motif et date (§7.2).
- `audit_logs` (§14.9) : actions sensibles (finance, permissions, QR, paramètres, prix, accès support). Les instantanés avant/après **excluent** les données sensibles (§14.9).
- **Événements métier persistés dès la Phase 4 [Précision]** : chaque Action écrit, dans la même transaction, ses événements dans la table `sync_events` du §14.8 (agrégat, type, charge utile, `occurred_at`, clé d'idempotence, nœud d'origine). En Cloud seul, cette table sert d'historique fiable pour les indicateurs (§26). En Phase 10, elle devient la file de synchronisation : rien à rétro-concevoir (§12.4 : « ne pas synchroniser uniquement des états finaux »).

## 11. PWA et réseau (§12)

| Niveau | Mise en œuvre | Phase |
|---|---|---|
| A — PWA + cache | Service worker `public/sw.js` (**[Précision Phase 8]** écrit à la main plutôt que `vite-plugin-pwa`, voir docs/12) : coquille pré-cachée d'après le manifeste de Vite. Menu en « réseau d'abord » avec repli sur la dernière version, rangée par table et datée. Panier en `localStorage` ; bandeau de connexion | 8 (bases posées dès la 4) |
| C — Cloud | Fonctionnement nominal | 1 à 7 |
| B — Edge LAN | Même image en `APP_NODE_ROLE=edge`, PostgreSQL local, DNS local, synchronisation par événements | 10, **après un prototype réseau** (§12.3) |

- **Règle absolue (niveau A)** : une commande non acceptée par un serveur s'affiche « **Non envoyée — réessayer** » avec la même clé d'idempotence. **Jamais** « Commande confirmée » (scénario 8).
- Pas d'envoi différé automatique d'une commande en arrière-plan sans retour visible au client : celui-ci pourrait avoir quitté la table, et la cuisine recevrait une commande sans client.

## 12. Modèle de données — précisions par rapport au cahier §14

Le cahier demande de normaliser le schéma conceptuel (§14). Voici les ajouts et précisions retenus :

| Table / champ | Changement | Raison (référence au cahier) |
|---|---|---|
| Tous les montants | `bigint` en unité mineure | Cohérence financière (§0.1 règle 11) |
| Tables enfants | + `establishment_id`, avec clés étrangères composites | Isolation multi-tenant (§13.4) |
| Champs texte du catalogue | JSONB traduisible `{"fr": "…", "en": "…"}` | Architecture prête pour l'anglais (en-tête, §24) |
| `users` | CHECK (email OU téléphone) ; + `locale` | §14.1 |
| `invitations` | **nouvelle** (email/téléphone, rôle, `token_hash`, `expires_at`, `accepted_at`) | Livrable de la Phase 1 : « inviter son équipe » |
| `user_roles` | + `organization_id`, `establishment_id` NULL ; `roles.scope`, `roles.is_system` | Deux portées (§11.2, §14.1) |
| `establishments` | + `business_day_cutoff`, `catalog_version` ; `settings` JSONB validé par une classe typée avec valeurs par défaut | §19 : « valeur par défaut raisonnable et validation métier » |
| `table_qr_tokens` | + `establishment_id`, `kind` (test/production), `printed_at` | §4.1, §5.4 |
| `customer_sessions` | + `table_id` | Contrôle de la table côté serveur |
| `categories` | + statut de disponibilité | §19 : « disponibilité par catégorie » |
| `products` | `availability_status` (`available` / `sold_out` / `hidden`) ; + `allergens`, `tags` JSONB, `max_quantity_per_order` | §6.1, §6.4 |
| `product_availability_windows` | **nouvelle** (jour de semaine, heure début, heure fin) | « Plages horaires » au pluriel (§6.1) |
| `product_area_restrictions` | **nouvelle** | « Disponible uniquement dans certaines zones » (§6.4) |
| `orders` | + `customer_session_id`, `idempotency_key` (unique par établissement), `business_date`, `catalog_version`, `version`, `is_test`, `late_warned_at`, `late_alerted_at`, `ready_at`, `delivered_at` | §4.3, §12.4, §18, §7.6 |
| `order_items` | + `establishment_id`, `preparation_ticket_id`, `delivered_at`, `cancelled_reason` | Suivi par ligne et livraison partielle (§7.2, scénario 5) |
| `delivery_assignment_items` | **nouvelle** : lignes concernées par une livraison | Livrer les boissons, puis les plats (scénario 5) |
| `service_requests` | **nouvelle** (type : appel serveur / addition / autre ; statut ; pris en charge par) | Route `assistance-request` (§15.2), scénario 12 |
| `order_number_counters` | **nouvelle** | Numérotation atomique |
| `idempotency_keys` | **nouvelle**, générique (portée, clé, empreinte de requête, réponse, expiration) | §15.1 |
| `invoice_orders` | **nouvelle** | Addition regroupée par table (§4.3) |
| `payments` | + `establishment_id`, `cash_session_id` NULL, `tip_amount`, `payer_label`, `voided_at`, `voided_by`, `void_reason` ; unique `(establishment_id, idempotency_key)` | §9.3, §9.4, scénario 14 |
| `sync_events` | Créée dès la Phase 4 et utilisée comme journal d'événements | §12.4, §26 |
| `plans`, `subscriptions`, `establishment_features` | Phase dédiée (voir plan) | §2.2 (grille administrable), §11.3 |

Chaque migration comprend : contraintes NOT NULL, CHECK sur les enums, clés étrangères, index sur `(establishment_id, …)` pour chaque filtre de liste (§18), et horodatages `timestamptz`.

## 13. Infrastructure

### Production (§23.1)

VPS Linux avec Docker Compose :
- `caddy` : reverse proxy, HTTPS automatique ;
- `app` : PHP-FPM 8.4 ;
- `queue` : worker de files ;
- `scheduler` : tâches planifiées ;
- `reverb` : serveur WebSocket ;
- `postgres` : PostgreSQL 18 ;
- `redis` ;
- stockage média compatible S3, ou disque local abstrait ;
- sauvegardes chiffrées hors serveur.

L'hébergeur n'apparaît nulle part dans le code (§23.1).

### Image

Un `Dockerfile` multi-étapes produit une image unique, utilisée en CI, en staging, en production et, plus tard, sur l'Edge :
- étape 1 : `composer install --no-dev` ;
- étape 2 : `npm ci && npm run build` ;
- étape 3 : runtime PHP 8.4 avec les extensions nécessaires (`pdo_pgsql`, `intl`, `gd`, `zip`, `bcmath`, `redis`).

### Développement

Voir [02-blocages-et-risques.md](02-blocages-et-risques.md), décision D1 : deux options selon les contraintes du poste.

### Environnements (§23.2)

`local`, `testing` (CI), `staging`, `production`. Aucune donnée réelle hors production sans anonymisation.

## 14. Conventions

| Sujet | Convention |
|---|---|
| Langue | Code, noms de tables et identifiants en **anglais** ; interface et documentation en **français** ; textes d'interface externalisés (`lang/fr`, `vue-i18n`) dès le départ |
| PHP | PSR-12 via **Pint** ; **Larastan** au niveau 8 minimum ; `declare(strict_types=1)` |
| TS / Vue | `<script setup lang="ts">`, TypeScript strict, ESLint + Prettier, Pinia pour l'état, composants accessibles (ARIA, contraste, cibles tactiles ≥ 44 px) |
| API | `/api/v1`, JSON ; erreurs au format RFC 9457 (`application/problem+json`) avec des codes métier stables ; pagination par curseur sur les historiques ; **OpenAPI** généré et versionné |
| Git | `main` protégée, branches `feat/…` ou `fix/…`, commits conventionnels, aucun force-push (§0.1 règle 5) |
| Secrets | Uniquement en variables d'environnement ; `.env.example` documenté ; `.env` ignoré par Git (§0.1 règle 6) |

## 15. Stratégie de tests (§21)

| Niveau | Outil | Contenu |
|---|---|---|
| Unitaires | Pest | Calcul des totaux, taxes et arrondis, validation des options, transitions d'état, statut dérivé des lignes, idempotence, soldes |
| Intégration / API | Pest + PostgreSQL réel | Chaque endpoint : succès, validation, permission refusée, **isolation tenant**, idempotence |
| Architecture | Pest `arch()` | Frontières entre modules, absence de `dd`/`dump`, `strict_types` |
| Concurrence | Pest + processus parallèles | Double soumission, double paiement, numérotation simultanée |
| Frontend | Vitest | Panier, formatage monétaire, état de connexion |
| E2E | Playwright | Scénario principal du §21.3 (13 étapes), en viewport mobile et tablette |

Les tests tournent sur **PostgreSQL** et non SQLite : contraintes, JSONB, verrous et `ON CONFLICT` doivent être testés sur le vrai moteur.
