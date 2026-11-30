# 13 — Chat, stocks et analytics (V1.1)

> Phase 9 (cahier §3.2 V1.1, §8.3, §10, §14.5, §14.7, §15.3, §17, §26).
> Règles numérotées à la suite de [12-pwa-reseau.md](12-pwa-reseau.md).

## 1. Périmètre

| Élément | Réalisé | Reporté |
|---|---|---|
| Chat lié à une commande (§8.3) | Conversation par commande, lu/non lu, anti-spam, clôture, notification du personnel | Pièces jointes |
| Stocks (§10, §3.2 V1.1 : « stocks et alertes de seuil ») | Articles de stock et unités, entrées, sorties, pertes, inventaires, seuils et alertes | **Recettes et déduction automatique** des ingrédients (V2 au §3.2) ; fournisseurs et bons de commande (§14.7) |
| Rapports avancés (§26) | Délais moyens, taux d'annulation et de réclamation, retards, ventes par jour et par heure | Prévisions (V2) |
| Exports (§17 : « protection des exports ») | CSV des ventes, des paiements et des caisses : permission dédiée, journalisés, limités, sans données personnelles des clients | Export comptable (V2) |

Modules : `Messaging` (chat, en plus des notifications), `Inventory` (nouveau), `Analytics` (rapports et exports).

## 2. Permissions ajoutées

| Clé | Autorise | Rôles système |
|---|---|---|
| `messages.handle` | Lire et répondre aux messages des clients, clôturer une conversation | Gérant, Responsable de salle, Serveur |
| `inventory.view` | Voir les stocks | Gérant, Gestionnaire de stock, Cuisine, Bar, Auditeur |
| `inventory.move` | Enregistrer entrées, sorties, pertes et inventaires | Gérant, Gestionnaire de stock, Cuisine, Bar |
| `inventory.manage` | Créer et modifier les articles de stock et leurs seuils | Gérant, Gestionnaire de stock |
| `reports.export` | Télécharger les exports | Gérant |

Le Propriétaire détient toutes les permissions.

## 3. Règles

### Chat lié à une commande (§8.3)
- **R157** — Une **conversation par commande**, ouverte au premier message. Elle est rattachée à la commande et à sa session client. Le client y accède par le **jeton de suivi** de sa commande, comme au suivi (R83) : il ne voit **que** sa conversation (§8.3 : « aucune divulgation des conversations d'autres tables »).
- **R158** — Chaque message est horodaté, et son auteur est identifié : « Vous » ou le prénom du membre du personnel côté client, « Client · table 08 » côté personnel. Texte seul, 1 à 500 caractères. L'historique est conservé, rien ne se supprime.
- **R159** — **Lu / non lu** : afficher une conversation marque lus les messages de l'autre partie. Le personnel voit le nombre de messages non lus par conversation.
- **R160** — **Anti-spam** : 5 messages par minute au plus et 30 par commande, par client. Au-delà, un refus clair est renvoyé (`429` ou `409 conversation_limit`). Le personnel n'est pas limité.
- **R161** — **Clôture** : le personnel (`messages.handle`) peut clôturer puis rouvrir une conversation. Une conversation clôturée n'accepte plus de message du client (`409 conversation_closed`), et l'écran l'indique. Une commande terminée depuis plus de 24 heures n'accepte plus de nouveau message.
- **R162** — Un message **ne modifie jamais** la commande (§8.3) : un ajout passe par une nouvelle commande, un problème par un signalement (R117).
- **R163** — Chaque message du client est diffusé (`CustomerMessageReceived`, §15.3) et notifié aux membres ayant `messages.handle` (R124). Une réponse est diffusée au client sur le canal de sa commande (R99), sans contenu dans l'événement : l'écran recharge la conversation.

### Stocks et alertes de seuil (§10, V1.1)
- **R164** — Un **article de stock** a un nom unique, une unité (`piece`, `g`, `kg`, `ml`, `l`), une quantité, un seuil d'alerte facultatif et, à titre informatif, un produit du menu associé. Les quantités sont des **décimaux exacts à 3 décimales au plus**, stockés en entiers (millièmes) : jamais de flottant.
- **R165** — **Mouvements** (`inventory.move`), en ajout seul, chacun avec l'auteur, l'heure et la quantité après mouvement :
  - entrée (réception, avec une référence facultative : fournisseur, bon de livraison) ;
  - sortie (utilisation) ;
  - perte (motif obligatoire).

  Une sortie ou une perte ne peut pas rendre la quantité négative (`409 stock_insufficient`) : l'écart se corrige par un inventaire.
- **R166** — **Inventaire** : on saisit les quantités comptées. Chaque écart produit un mouvement d'ajustement, et l'inventaire est conservé avec les quantités attendues et comptées.
- **R167** — **Alerte de seuil** : quand la quantité passe au seuil ou en dessous, une alerte (`stock_low`) est notifiée **une fois** aux membres ayant `inventory.manage`. Elle se réarme quand la quantité repasse au-dessus du seuil. Les articles sous le seuil apparaissent dans le tableau de bord (§11.1).
- **R168** — **Pas de déduction automatique** à la vente dans cette version (§3.2 : recettes en V2). Rendre un produit épuisé reste une action manuelle (R67, §10.1). Un article arrivé à zéro le signale, sans rien changer au menu.

### Rapports avancés (§26)
- **R169** — Indicateurs de performance sur une période, hors commandes de test :

  | Indicateur | Définition |
  |---|---|
  | Délai d'acceptation | Moyenne de (acceptée − reçue), commandes acceptées |
  | Délai de préparation | Moyenne de (prête − acceptée), commandes devenues prêtes |
  | Délai de service | Moyenne de (servie − prête), commandes servies |
  | Taux d'annulation | (refusées + annulées) ÷ commandes reçues |
  | Taux de réclamation | Commandes avec au moins un signalement (R117) ÷ commandes facturables |
  | Commandes en retard | Commandes ayant dépassé le seuil d'avertissement (R105), et leur part |
  | Commandes par session de table | Commandes reçues ÷ sessions de table concernées |
  | Ventes par jour et par heure | Nombre et CA brut, par journée d'exploitation et par heure locale de réception |

  « Taux de commandes dupliquées » (§26) : la duplication est **empêchée par construction** (R75, contrainte unique en base). Aucun chiffre n'est inventé : le rapport l'indique.

### Exports protégés (§17)
- **R170** — Trois exports CSV (UTF-8, séparateur « ; », pour un tableur français), pour une période d'un an au plus :
  - **ventes** (une ligne par article vendu) ;
  - **paiements** ;
  - **sessions de caisse**.
- **R171** — Exports réservés à `reports.export`, limités à 10 par minute, **journalisés** (auteur, type, période). Ils ne contiennent **aucune donnée personnelle des clients** (ni nom, ni téléphone, ni remarque) ; les membres du personnel apparaissent par leur nom.

## 4. Événements diffusés (§15.3)

| Événement | Canaux |
|---|---|
| `CustomerMessageReceived` | salle |
| `ConversationUpdated` (réponse, lecture, clôture) | salle, suivi de la commande |

Les stocks ne sont pas diffusés en temps réel : l'écran se recharge après chaque action, et les alertes de seuil passent par les notifications (R167).

## 5. API

Toutes les routes d'établissement passent par `establishment.context` (404 hors de l'établissement) et figurent dans `tests/Feature/Tenancy/IsolationTest.php`.

| Méthode et chemin | Permission | Rôle |
|---|---|---|
| `GET /public/orders/{trackingToken}/messages` | jeton de suivi | Échange vu par le client ; marque les réponses comme lues |
| `POST /public/orders/{trackingToken}/messages` | jeton de suivi, `throttle:chat` | Message du client (1 à 500 caractères) |
| `GET /establishments/{id}/conversations` | `messages.handle` | Échanges, non lus d'abord ; `meta.unread` |
| `GET …/conversations/{conversation}` | `messages.handle` | Détail ; ouvrir vaut lecture |
| `POST …/conversations/{conversation}/messages` | `messages.handle` | Réponse du personnel |
| `POST …/conversations/{conversation}/close` · `reopen` | `messages.handle` | Clôture, réouverture (R161) |
| `GET …/stock-items` | `inventory.view` | Articles ; `meta.can_move`, `meta.can_manage`, `meta.low` |
| `POST …/stock-items` · `PATCH …/stock-items/{item}` | `inventory.manage` | Fiche article (nom, unité, seuil, produit, statut) |
| `POST …/stock-items/{item}/movements` | `inventory.move` | Entrée, sortie, perte (motif obligatoire) |
| `GET …/stock-items/{item}/movements` | `inventory.view` | 100 derniers mouvements |
| `POST …/stock-counts` | `inventory.move` | Inventaire (lignes : article, quantité comptée) |
| `GET …/reports/performance?from&to` | `reports.view` | Indicateurs R169 |
| `GET …/exports/{sales\|payments\|cash}?from&to` | `reports.export`, 10/min | CSV R170 |

Codes d'erreur métier : `conversation_closed` (409), `conversation_limit` (409), `stock_insufficient` (409, `context.available`), `stock_item_archived` (409), `stock_unit_locked` (409), `stock_item_name_taken` (422), `product_not_found` (422), `report_period_invalid` (422), `report_period_too_long` (422).

### Formats

- **Quantités de stock** : chaînes décimales exactes (`"7.5"`, `"0.001"`), virgule ou point acceptés en saisie, 3 décimales au plus ; stockées en millièmes entiers (`App\Modules\Inventory\Support\Quantity`).
- **Taux** : entiers en pour mille (`cancellation_rate_per_mille`), durées en secondes entières, commandes par session en centièmes. `null` quand l'indicateur n'est pas mesurable (aucune commande), jamais 0 inventé.
- **CSV** : UTF-8 avec BOM, séparateur `;`, fin de ligne CRLF, toutes les cellules entre guillemets. Une cellule qui commencerait par `=`, `+`, `-`, `@`, tabulation ou retour chariot (hors nombre négatif) est préfixée d'une apostrophe : pas d'injection de formule dans le tableur.

## 6. Interfaces

- **Client — page de suivi** : bloc « Écrire à l'établissement » (`OrderChat.vue`), replié par défaut, avec le nombre de réponses non lues. Il partage la connexion temps réel et le canal de suivi de la page (même fonction d'autorisation). Clôture, limite et débit sont expliqués en clair ; le client est invité à s'adresser au personnel pour modifier sa commande.
- **Pro — Messages** (`messages.handle`) : liste à gauche (non lus en tête, commande, table), échange à droite, réponse, clôture ou réouverture. Temps réel sur le canal de la salle ; la notification `customer_message` ouvre directement l'échange.
- **Pro — Stocks** (`inventory.view`) : liste avec quantité, seuil et badge « Sous le seuil » ; mouvement, historique, archivage ; mode inventaire qui ne touche que les articles saisis ; création réservée à `inventory.manage`. La notification `stock_low` mène à cet écran.
- **Pro — Rapports** : section Performance (définitions rappelées, « non mesurable » plutôt qu'un zéro) et, avec `reports.export`, trois boutons d'export. Un refus du serveur n'est jamais présenté comme un fichier (`apiDownload`).
- **Tableau de bord** : la ligne « Alertes de stock » liste désormais les articles sous leur seuil.

## 7. Tests

- `tests/Feature/Messaging/ChatTest.php` : échange complet, lecture, notification, diffusion ; isolation par jeton et par établissement ; R162 (commande inchangée) ; validation, 30 messages, 24 h, 5 messages par minute ; clôture et réouverture ; permissions.
- `tests/Feature/Inventory/StockTest.php` : quantités exactes, perte motivée, refus du négatif, journal en ajout seul ; alerte unique et réarmement ; inventaire et rollback sur article étranger ; nom unique, unité figée, produit du menu, archivage ; consultation, mouvement, gestion.
- `tests/Feature/Analytics/PerformanceExportTest.php` : indicateurs R169, exclusion des commandes de test ; CSV ventes sans donnée client et journalisé ; paiements et caisse, formules neutralisées ; permission et période.
- `tests/Feature/Tenancy/IsolationTest.php` : les 13 nouvelles routes d'établissement.
- Vitest : `apiDownload` (nom du fichier, aucun fichier sur refus).
- E2E `tests/e2e/phase9-management.spec.ts` : client ↔ gérant en direct jusqu'à la clôture ; stock, alerte, notification, tableau de bord, inventaire, export CSV téléchargé.

## 8. Limites connues

- **Pas de déduction automatique** à la vente ni de recettes (R168, V2) : le stock ne bouge que par mouvements et inventaires.
- Le temps réel de la messagerie passe par le canal de la salle, autorisé par `floor.view`. Un rôle personnalisé qui aurait `messages.handle` sans `floor.view` voit les messages par actualisation périodique (annoncée par l'indicateur), pas en direct.
- Le chat n'envoie ni SMS ni notification push au client : il voit les réponses sur sa page de suivi (R158).
- Les exports sont générés en une requête (période d'un an au plus). Une génération en tâche de fond sera nécessaire si les volumes d'un établissement le justifient (§18).
- Les rapports n'ont pas encore de graphiques élaborés : répartition horaire en barres simples, ventes par journée en liste.
