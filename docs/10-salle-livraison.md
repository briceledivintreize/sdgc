# 10 — Salle et livraison : service à table, demandes des clients, plan de salle, notifications

> Phase 6 (cahier §4.2 points 11 à 13, §5.2, §5.3, §7.2, §7.5, §8.1, §8.2, §14.4, §14.5, §15.2, §15.3 ; scénarios 5, 12, 16 ; décision D5).
> Règles numérotées à la suite de [09-operations-temps-reel.md](09-operations-temps-reel.md).

## 1. Parcours

```
Poste : ligne « prête » ──► écran Service (salle) : à servir, table et zone en évidence
                               │ affecter un serveur (ou « je m'en occupe »)
                               │ prise en charge (facultative)
                               ▼
                         livraison confirmée PAR LIGNE ──► « servie »
                               │ article manquant / erreur ──► signalement tracé
Client : appeler un serveur / demander l'addition ──► écran Service + notification
```

Répartition des modules :
- `Ordering` porte les **affectations de livraison** et les **signalements** (cahier §14.4 : `delivery_assignments` est rattaché aux commandes). Une confirmation modifie la commande, ses lignes et l'affectation dans une seule transaction, comme en Phase 5.
- `FloorManagement` porte les **demandes des clients** (`service_requests`, D5) et le **plan de salle**.
- `Messaging` (nouveau) porte les **notifications dans l'application** (§14.5 `notifications`).

## 2. Permissions ajoutées

| Clé | Autorise | Rôles système |
|---|---|---|
| `delivery.assign` | Affecter une commande à un serveur | Gérant, Responsable de salle |
| `delivery.confirm` | Prendre en charge, confirmer la livraison, signaler un problème, s'affecter soi-même | Gérant, Responsable de salle, Serveur |
| `service_requests.handle` | Prendre en charge et traiter les demandes des clients | Gérant, Responsable de salle, Serveur, Caissier |

Le Propriétaire détient toutes les permissions.

## 3. Règles

### Écran « Service » (§7.5)
- **R109** — L'écran liste les commandes qui ont au moins une ligne **prête et non servie**, ou qui sont en cours de service. La **table et la zone** sont en évidence : elles viennent de la session de table, le serveur ne les devine jamais (§7.5). Chaque commande montre les lignes prêtes, les lignes encore en préparation, le serveur affecté et les signalements ouverts. L'ordre est stable : urgentes d'abord, puis la plus ancienne « prête ».
- **R110** — L'écran montre aussi l'**historique des livraisons** de la journée : les dernières commandes servies, avec l'heure et le serveur.

### Affectation et livraison (§7.2, §7.5)
- **R111** — **Affecter** une commande à un serveur exige `delivery.assign`. Le serveur doit être un membre actif détenant `delivery.confirm`. S'affecter **soi-même** (« je m'en occupe ») suffit avec `delivery.confirm`. Une commande a au plus **une affectation active** : une nouvelle affectation remplace la précédente, qui reste dans l'historique.
- **R112** — **Prise en charge** (facultative) : le serveur indique qu'il part servir. Sans affectation, il est affecté d'office. Si toutes les lignes sont prêtes, la commande passe « en cours de service » (`out_for_delivery`).
- **R113** — **Confirmation de livraison, par ligne** : seules les lignes **prêtes** peuvent être confirmées servies, toutes ou une sélection. Le statut global est **déduit des lignes** (R80) : si les boissons sont servies avant les plats, la commande est « en partie servie », puis « servie » quand tout l'est (scénario 5). **[Précision]** Transitions ajoutées : `ready → partially_delivered | delivered`, car la prise en charge reste facultative.
- **R114** — « Servie » n'arrive **que** par cette confirmation, jamais parce que la cuisine a marqué la commande prête (§7.2).
- **R115** — La confirmation est **idempotente** : confirmer de nouveau une ligne déjà servie ne change rien et ne produit pas d'erreur. Une ligne qui n'est pas prête est refusée (`409 item_not_ready`).
- **R116** — Une commande servie ne libère **pas** la table (§5.2) : la clôture de la session reste une action explicite (R29).

### Signalements (§7.5)
- **R117** — Un serveur peut **signaler** un article manquant, une erreur ou un autre problème, sur une ligne ou sur toute la commande, avec une note facultative (200 caractères au plus). Le signalement **ne modifie pas la commande** (§7.2 : une modification passe par une action historisée). Il est tracé dans le fil de la commande, affiché sur le tableau, sur l'écran Service et sur l'écran du poste concerné, et notifié (R124).
- **R118** — Un signalement se **résout** avec `delivery.confirm` ou `orders.accept`. La résolution est tracée : auteur, heure, note.

### Demandes des clients (D5, §4.2 points 11 et 13, §15.2)
- **R119** — Depuis son téléphone, le client peut **appeler un serveur** ou **demander l'addition**, avec une note facultative (200 caractères au plus). La table vient de la session client, comme pour une commande (R43).
- **R120** — Une seule demande **en cours** par type et par session client : répéter l'appui renvoie la même demande, sans doublon. Les demandes sont limitées par session et par adresse IP.
- **R121** — Chaque type peut être désactivé par l'établissement (`service.call_waiter_enabled`, `service.bill_request_enabled`, activés par défaut). Une demande désactivée est refusée (`409 service_request_disabled`), et le bouton n'est pas affiché.
- **R122** — Statuts : `open` (envoyée), `acknowledged` (prise en charge, avec son auteur), `resolved` (traitée). Le client voit l'état de ses demandes en direct. **Demander l'addition ne déclenche aucun paiement** : le personnel apporte l'addition, et le paiement se fait auprès de lui (§3.2, Phase 7). L'écran l'indique au client.
- **R123** — Clôturer la session de table **annule** les demandes encore ouvertes de cette table : le groupe suivant ne voit pas les demandes du précédent.

### Notifications dans l'application (§8.1)
- **R124** — Le personnel reçoit des notifications **ciblées** (§25.4) :

  | Type | Destinataires |
  |---|---|
  | `order_ready` : des lignes sont prêtes à servir | le serveur affecté ; à défaut, le responsable de la session de table ; à défaut, tous les membres ayant `delivery.confirm` |
  | `service_request` : un client appelle ou demande l'addition | les membres ayant `service_requests.handle` |
  | `order_issue` : un problème est signalé | les membres ayant `orders.accept`, et le personnel attribué au poste de la ligne concernée |
  | `delivery_assigned` : une commande vous est affectée | le serveur affecté, s'il ne s'est pas affecté lui-même |

  Les destinataires sont les membres actifs de l'établissement et les propriétaires de l'organisation, qui y accèdent sans adhésion, filtrés par permission.

- **R125** — Une notification est personnelle : lue ou non lue, par destinataire. Elle arrive en temps réel sur le canal privé `user.{id}`, que seul son destinataire peut écouter. Elle est créée **après** la validation de l'opération. Les notifications ne sont **jamais** le seul moyen de réception : les écrans font foi (§8.1).

### Plan de salle (§5.2, §5.3, §16.3)
- **R126** — Le plan montre, zone par zone, chaque table avec son statut. Pour une table occupée, il affiche l'heure d'ouverture, les convives, le serveur responsable, le nombre de commandes en cours, les lignes prêtes à servir et les demandes ouvertes. Il se met à jour en temps réel (canal `establishment.{id}.floor`).
- **R127** — **[Précision]** On ne peut **pas clôturer** une session de table tant qu'une de ses commandes est en cours (ni servie, ni refusée, ni annulée) : `409 session_has_active_orders`. Sinon, le téléphone du client perdrait le suivi de plats encore en cuisine. Le gérant annule d'abord, avec un motif, une commande qui ne sera pas servie.

## 4. Paramètres d'établissement introduits (§19)

| Clé | Valeurs | Défaut | Permission |
|---|---|---|---|
| `service.call_waiter_enabled` | booléen | `true` | `establishment.update` |
| `service.bill_request_enabled` | booléen | `true` | `establishment.update` |

## 5. Événements diffusés (§15.3)

| Événement | Canaux |
|---|---|
| `DeliveryAssigned` | commandes, salle |
| `OrderDelivered` (livraison confirmée, totale ou partielle) | commandes, salle, postes concernés, suivi client |
| `OrderIssueReported`, `OrderIssueResolved` | commandes, salle, postes concernés |
| `CustomerRequestReceived`, `ServiceRequestUpdated` | salle, session client |
| `TableSessionOpened`, `TableSessionClosed`, `TableStatusChanged` | salle |
| `NotificationCreated` | `user.{id}` |

Tous les événements de commande de la Phase 5 sont aussi envoyés au canal de la salle. Le contenu reste minimal (R100).

Canaux ajoutés (R99) :

| Canal | Qui peut écouter |
|---|---|
| `establishment.{id}.floor` | Personnel ayant `floor.view` |
| `user.{id}` | Ce membre seulement |
| `customer-session.{id}` | Le téléphone de cette session client, autorisé par son cookie (`POST /public/realtime-auth`) |

## 6. API (Phase 6)

| Méthode et chemin | Accès | Rôle |
|---|---|---|
| `GET /establishments/{e}/service/orders` | `orders.view` | Écran Service : commandes à servir (R109), livraisons du jour (R110), liste des serveurs si `delivery.assign` |
| `POST /establishments/{e}/orders/{id}/assign` | `delivery.assign`, ou `delivery.confirm` pour soi | `user_id` facultatif (soi par défaut) ; `422 delivery_assignee_invalid` ; `409 order_not_serviceable` |
| `POST /establishments/{e}/orders/{id}/pick-up` | `delivery.confirm` | Prise en charge ; `409 nothing_to_serve`, `409 order_on_hold` |
| `POST /establishments/{e}/orders/{id}/deliver` | `delivery.confirm` | `item_ids` facultatif (toutes les lignes prêtes par défaut) ; `409 item_not_ready`, `409 nothing_to_serve` |
| `POST /establishments/{e}/orders/{id}/issues` | `delivery.confirm` | Signalement : `kind` (`missing`, `wrong`, `other`), `item_id` et `note` facultatifs |
| `POST /establishments/{e}/order-issues/{id}/resolve` | `delivery.confirm` ou `orders.accept` | Résolution, `note` facultative |
| `GET /establishments/{e}/floor/overview` | `floor.view` | Plan de salle (R126) |
| `GET /establishments/{e}/service-requests` | `floor.view` | Demandes en cours et dernières traitées |
| `POST /establishments/{e}/service-requests/{id}/acknowledge` · `…/resolve` | `service_requests.handle` | Prise en charge, traitement ; `409 service_request_closed` |
| `GET /establishments/{e}/notifications` · `POST …/notifications/{id}/read` · `POST …/notifications/read-all` | membre | Notifications personnelles et nombre de non lues |
| `GET /public/service-requests` | session client | Demandes de ce téléphone, fonctions activées, canal temps réel |
| `POST /public/service-requests` | session client, limité par session et par IP | `type` (`call_waiter`, `bill`), `note` facultative ; `201` à la création, `200` si une demande du même type est déjà en cours ; `409 service_request_disabled` |
| `POST /public/realtime-auth` | session client | Autorisation du canal `customer-session.{id}` |

Le détail d'une commande comporte désormais le serveur affecté et les signalements. Clôturer une session avec une commande en cours renvoie `409 session_has_active_orders` (R127).

## 7. Interfaces

**Pro** :
- **Service** (onglet visible avec `floor.view`), sur un seul écran tablette :
  - les demandes des clients, avec « Je prends » et « Traitée » ;
  - les commandes à servir, table et zone en grand : lignes prêtes (« Servi » par ligne), lignes encore en préparation, serveur affecté, « Je m'en occupe », « Affecter à », « Je pars servir », « Tout est servi », « Signaler un problème » et « Résolu » ;
  - le plan de salle par zone : statut, ouverture, couverts, responsable, commandes en cours, lignes à servir, demandes ;
  - les livraisons du jour, avec l'heure et le serveur ;
  - un indicateur de connexion et un son activable.
- **Cloche de notifications** dans l'en-tête de l'établissement : nombre de non lues, liste, « Tout marquer comme lu ». Chaque notification mène à l'écran concerné.
- **Tableau des commandes** : serveur affecté et signalements sur chaque carte et dans le détail. **Postes** : bandeau « Problème signalé » sur le ticket concerné. **Historique et règles** : activation de l'appel serveur et de la demande d'addition.

**Client** : sur le menu, « mes commandes » et la page de suivi, des boutons « Appeler un serveur » et « Demander l'addition », avec une précision facultative. L'écran rappelle que le paiement se fait auprès du personnel, puis indique en direct que la demande est transmise, puis prise en charge.

## 8. Tests

- Pest, `tests/Feature/Ordering/ServiceTest.php` :
  - scénario 5 (boissons puis plats, suivi des lignes, historique) ;
  - « servie » jamais sans confirmation ; lignes non prêtes refusées, répétition sans effet ;
  - affectation (permissions, remplacement, notification), prise en charge, accès réservé à la salle, commande en attente ;
  - table non libérée et clôture refusée tant qu'une commande est en cours ;
  - signalement visible au poste, notifié et résolu ; notifications « prêt » ciblées ; diffusion de la livraison.
- Pest, `tests/Feature/FloorManagement/ServiceRequestTest.php` : scénario 12, prise en charge et traitement, fonctions désactivées, validation, annulation à la clôture, canal de la session client, plan de salle.
- Pest, `tests/Feature/Messaging/NotificationTest.php` : notifications personnelles et non lues, membres actifs seulement, rien si l'opération est annulée, canal personnel.
- Les nouvelles routes d'établissement sont dans `IsolationTest`.
- Playwright, `tests/e2e/phase6-service.spec.ts`, en tablette, avec un vrai serveur Reverb :
  - l'écran Service reçoit la commande sans rechargement, table et zone en évidence ;
  - le serveur sert les boissons, puis les plats ; le client voit chaque étape, et la table reste occupée ;
  - le client demande l'addition ; la demande apparaît sur l'écran, sur le plan et dans les notifications, puis le client voit sa prise en charge.

## 9. Limites connues (à traiter dans les phases indiquées)

- **Addition et paiement** : la demande d'addition prévient le personnel, sans montant ni paiement. L'addition, les paiements et la caisse arrivent en Phase 7.
- **Signalement** : il alerte et il est tracé, mais ne refait pas l'article. Pour le refaire, une nouvelle commande est passée, ou la commande est annulée avec un motif. La modification historisée d'une commande reste à concevoir avec la finance (Phase 7).
- **Plan de salle** : il est présenté en grille, zone par zone, sans disposition dessinée des tables.
- **Notifications** : elles s'affichent dans l'application. Pas de notifications push navigateur (V1.1, §3.2) ni de SMS ou WhatsApp. Les anciennes notifications ne sont pas purgées (politique de conservation en Phase 11).
- **Réservations** (statut « réservée ») : statut manuel seulement ; la gestion des réservations est en V1.1 (§3.2).
