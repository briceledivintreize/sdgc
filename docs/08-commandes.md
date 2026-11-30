# 08 — Commandes : menu public, panier, soumission, suivi

> Phase 4 (cahier §4.2 à §4.5, §7.1 à §7.3, §12.4, §14.4, §15.2 ; scénarios 1, 2, 6, 7 ; décision D4)
> Règles numérotées à la suite de [07-catalogue.md](07-catalogue.md).

## 1. Parcours

```
Scan du QR → session client (Phase 2) → menu public → panier (navigateur)
          → confirmation → POST /public/orders (clé d'idempotence)
          → commande « reçue » → suivi /o/{jeton}
```

Le module `Ordering` porte les commandes, les lignes, la numérotation, l'historique de statuts et le journal d'événements.

## 2. Permissions ajoutées

| Clé | Autorise | Rôles système |
|---|---|---|
| `orders.view` | Voir les commandes de l'établissement | Gérant, Responsable de salle, Serveur, Caissier, Cuisine, Bar, Auditeur |
| `orders.toggle_acceptance` | Ouvrir ou suspendre la prise de commandes | Gérant, Responsable de salle |

Les actions sur les commandes (accepter, refuser, préparer…) arrivent en Phase 5, avec leurs permissions.

## 3. Règles

### Menu public (§4.2, §16.2, §18)
- **R66** — Le menu n'est accessible qu'avec une **session client** valide (cookie posé au scan). On connaît ainsi la table, donc la zone : les restrictions de zone (R51) s'appliquent.
- **R67** — Il présente les produits **publiés** : disponibles ou épuisés. Un produit épuisé, hors de ses horaires ou d'une option épuisée reste **visible mais non commandable**, avec la raison. Les brouillons et les catégories masquées n'apparaissent pas.
- **R68** — La structure du menu est **mise en cache par version du catalogue** (R64). Toute modification la renouvelle immédiatement. La disponibilité à l'instant T (horaires, zone) est recalculée à chaque requête.
- **R69** — Le menu reste consultable quand les commandes sont suspendues, avec un bandeau explicite.

### Panier (§4.4)
- **R70** — Le panier vit dans le navigateur, par table. Il affiche articles, options, quantités, remarques, prix unitaires, sous-totaux et total **indicatifs**. Le serveur recalcule tout à la confirmation (§4.4 : « le navigateur ne fait jamais autorité sur les prix »).

### Soumission (§4.4, §7.1, §12.4)
- **R71** — Une commande est **refusée** dans chacun des cas suivants, avec un code d'erreur stable :
  - session client absente ou expirée : `customer_session_required` ;
  - commandes suspendues : `orders_paused` ;
  - table hors service : `table_unavailable` ;
  - au moins une ligne invalide : `items_unavailable` ou `order_invalid`. La réponse détaille **chaque ligne** concernée et sa raison, et le panier est conservé (scénario 6).
- **R72** — Chaque ligne est revalidée côté serveur :
  - le produit est publié et commandable maintenant, dans la zone de la table ;
  - la quantité est comprise entre 1 et la quantité maximale du produit (99 à défaut) ;
  - les options appartiennent au produit et sont disponibles ;
  - chaque groupe respecte son minimum et son maximum, et chaque groupe obligatoire est renseigné ;
  - une option n'apparaît qu'une fois ;
  - la remarque n'est acceptée que si l'établissement l'autorise, et fait 200 caractères au plus.
- **R73** — **Les prix envoyés par le navigateur sont ignorés.** Le serveur calcule :
  - prix unitaire = prix du produit + suppléments des options ;
  - total de ligne = prix unitaire × quantité ;
  - taxe de ligne selon R59 (TTC par défaut).

  Totaux de la commande :
  - **en TTC** : total = somme des lignes, la taxe y est incluse et affichée ;
  - **en HT** : total = somme des lignes + taxes.

  Pas encore de remise ni de frais de service : ils valent 0 et viendront avec le §19.
- **R74** — Les lignes conservent une **copie figée** : nom du produit dans toutes ses langues, prix unitaire, options (groupe, nom, supplément), taux de taxe et poste de préparation, celui du produit ou à défaut le poste par défaut. Supprimer ou modifier le produit ensuite ne change rien aux commandes passées (§14.4).
- **R75** — **Idempotence** (scénario 7, §25.3) :
  - le navigateur génère une **clé d'idempotence** (UUID) à l'ouverture de la confirmation et la réutilise à chaque nouvel essai ;
  - même clé et même contenu : la **même commande** est renvoyée ;
  - même clé et contenu différent : `409 idempotency_conflict` ;
  - une contrainte unique en base garantit le résultat même en cas de requêtes simultanées.
- **R76** — Numérotation :
  - un numéro lisible, **unique par établissement et par journée d'exploitation**, affiché sur 3 chiffres (« 042 ») ;
  - la journée commence à l'heure de bascule `orders.business_day_cutoff`, **05:00** par défaut (D4) : une commande passée à 02:00 appartient à la soirée de la veille ;
  - l'attribution est atomique (`INSERT … ON CONFLICT … RETURNING`).
- **R77** — Session de table :
  - la commande est rattachée à la session de table de la session client ;
  - à défaut, à la seule session ouverte de la table ;
  - à défaut, **une session est ouverte automatiquement** et la table passe à « occupée » (§5.2, précision R31). La session client y est alors rattachée, et les commandes suivantes de la tablée la rejoignent.
- **R78** — Une commande passée depuis un **QR de test** est marquée `is_test`. Elle sera exclue des rapports (Phase 7).
- **R79** — Nom et téléphone du client : **facultatifs par défaut** (D4). Ils peuvent être rendus obligatoires par l'établissement. Le téléphone est normalisé (R2).

### États (§7.1, §7.2)
- **R80** — Une commande naît au statut `submitted` (« reçue ») et ses lignes au statut `pending`. `DRAFT` n'existe que dans le panier (E1). Les transitions suivantes sont définies et testées dès maintenant, et seront utilisées à partir de la Phase 5 :

  ```
  submitted → accepted | rejected
  accepted → in_preparation | on_hold | cancelled
  in_preparation → partially_ready | ready | on_hold | cancelled
  partially_ready → ready | partially_delivered
  ready → out_for_delivery
  out_for_delivery → partially_delivered | delivered
  partially_delivered → delivered
  on_hold → in_preparation
  delivered → closed
  ```

  Le statut global se **déduit des lignes** après acceptation (docs/01-architecture.md §7.2).

  **Complété en Phase 5** ([09-operations-temps-reel.md](09-operations-temps-reel.md), R88, R89, R95) : `accepted → partially_ready | ready`, `partially_ready | ready → cancelled`, `on_hold → accepted | cancelled`.
- **R81** — Chaque changement de statut est enregistré dans `order_status_history` (qui, quand, motif), en commençant par la création (∅ → `submitted`).
- **R82** — Chaque commande soumise écrit un événement `OrderSubmitted` dans le journal `sync_events`, **dans la même transaction**. C'est l'historique fiable des indicateurs (§26), puis la file de synchronisation Edge (Phase 10).

### Suivi (§4.2, §8.2)
- **R83** — Le client suit sa commande par un **jeton de suivi** secret (`/o/{jeton}`). La recherche se fait par son hash SHA-256. Une copie **chiffrée** avec la clé de l'application (comme les jetons QR, R33) permet de renvoyer le même lien lors d'un nouvel essai (R75) et dans « mes commandes ». Le client retrouve « mes commandes » grâce à sa session client.
- **R84** — Le suivi affiche le numéro, le statut, les articles et le total. Tant que le temps réel n'existe pas (Phase 5), la page **s'actualise périodiquement** et le dit (§8.2 : mécanisme de repli). Aucun délai n'est annoncé (§7.6).

### Ouverture des commandes
- **R85** — On ne peut **ouvrir** la prise de commandes que si au moins un produit est publié et commandable. La suspendre est toujours possible. Chaque changement est journalisé.

## 4. Paramètres d'établissement introduits (§19)

| Clé | Valeurs | Défaut | Permission |
|---|---|---|---|
| `orders.require_customer_name` | booléen | `false` | `establishment.update` |
| `orders.require_customer_phone` | booléen | `false` | `establishment.update` |
| `orders.allow_notes` | booléen | `true` | `establishment.update` |
| `orders.business_day_cutoff` | `HH:MM` | `05:00` | `establishment.update` |

## 5. API (Phase 4)

| Méthode et chemin | Accès | Rôle |
|---|---|---|
| `GET /api/v1/public/menu` | session client | Menu de la table (R66 à R69), réglages de commande, mode test |
| `POST /api/v1/public/orders/quote` | session client | **Devis** : mêmes contrôles et même calcul que la soumission, sans rien enregistrer. Le panier affiche ainsi les taxes et le total du serveur (§4.4), et signale les lignes devenues indisponibles avant la confirmation |
| `POST /api/v1/public/orders` | session client, en-tête `Idempotency-Key` (UUID), limité par session et par IP | Soumission. `201` à la création, `200` pour un renvoi de la même clé, `409 idempotency_conflict`, `422 items_unavailable` / `order_invalid` avec `context.items[]` |
| `GET /api/v1/public/orders/{jeton}` | jeton de suivi | Suivi : numéro, statut, articles, totaux |
| `GET /api/v1/public/my-orders` | session client | Commandes de cette session |
| `PUT /api/v1/establishments/{e}/order-acceptance` | `orders.toggle_acceptance` | Ouvrir (`422 no_product_on_sale` sans produit en vente) ou suspendre |
| `GET /api/v1/establishments/{e}/orders` | `orders.view` | Commandes d'une journée d'exploitation (aujourd'hui par défaut), filtre par statut |
| `GET /api/v1/establishments/{e}/orders/{id}` | `orders.view` | Détail : lignes figées, coordonnées, historique |

Les montants sont toujours renvoyés sous la forme `{amount, currency, decimal}` : `amount` est l'entier en unité mineure, `decimal` sert à l'affichage.

Autres codes d'erreur : `idempotency_key_required` (400), `customer_name_required`, `customer_phone_required` et `customer_phone_invalid` (422).

## 6. Interfaces

**Client** (`/q/{jeton}`, puis `/menu`, `/panier` et `/commandes` ; `/o/{jeton}` pour le suivi) :
- vérification de la table, puis menu par catégories avec une recherche insensible aux accents ;
- fiche produit avec options guidées (minimum, maximum, obligatoire), quantité et remarque ;
- panier conservé dans le navigateur, par QR Code. Il affiche le devis du serveur, ou sans réseau un total **indicatif** présenté comme tel ;
- confirmation : la clé d'idempotence est enregistrée **avant** l'envoi. Si le serveur est injoignable, l'écran dit que la commande n'a **pas** été envoyée et propose de réessayer avec la même clé. Un double appui ou un renvoi après coupure donnent **une seule** commande ;
- suivi actualisé toutes les 15 secondes. L'écran l'annonce, affiche l'heure de la dernière mise à jour et avertit si l'actualisation échoue.

**Pro** :
- onglet **Commandes** (`orders.view`) : liste de la journée, filtres, détail et historique, actualisation périodique annoncée ; règles de commande (`establishment.update`) ;
- **Vue d'ensemble** : bouton Ouvrir / Suspendre les commandes (`orders.toggle_acceptance`).

## 7. Tests

- Pest, `tests/Feature/Ordering/*` :
  - soumission, prix TTC et HT, copies figées ;
  - scénarios 6 et 7, numérotation et bascule de journée ;
  - session de table ouverte automatiquement, QR de test, historique, journal d'événements, transaction annulée ;
  - devis, menu, suivi, « mes commandes », vue du personnel, ouverture des commandes, isolation.
- Pest, `tests/Unit/Ordering/OrderStatesTest.php` : transitions R80, statut déduit des lignes, journée d'exploitation.
- Les nouvelles routes d'établissement sont couvertes par `tests/Feature/Tenancy/IsolationTest.php`.
- Vitest, `resources/js/client/cart.spec.ts` : regroupement, plafonds, clé renouvelée, aucun prix envoyé.
- Playwright, `tests/e2e/phase4-orders.spec.ts`, en mobile et en tablette :
  - commande complète depuis un téléphone ;
  - réponse perdue après enregistrement, puis double appui : une seule commande ;
  - produit épuisé pendant la commande, panier conservé ;
  - aucun code de l'espace pro chargé côté client.

## 8. Limites connues (à traiter dans les phases indiquées)

- ~~Pas encore de temps réel~~ et ~~aucune action sur les commandes~~ : **traités en Phase 5** (docs/09).
- **Pas de remise ni de frais de service** (valeurs à 0) : §19, avec la partie finance.
- **Pas de mode dégradé hors ligne** : sans réseau, la commande n'est pas envoyée et l'écran le dit. La file locale et la PWA arrivent en Phase 8.
- **Filtres du menu** (allergènes, tags) : seule la recherche texte est proposée. Les allergènes sont enregistrés mais pas encore affichés au client.
- **Notification « commande prête »** (§4.2, point 12) : la page de suivi l'affiche en temps réel depuis la Phase 5. Les notifications push restent à venir (§8.2).
- L'historique du personnel est limité à 500 commandes par journée, sans pagination.
