# 09 — Opérations en temps réel : tableau des commandes, postes de préparation, retards

> Phase 5 (cahier §7.1 à §7.4, §7.6, §8.1, §8.2, §15.3, §16.3, §19 ; scénarios 3, 4, 13, 18).
> Règles numérotées à la suite de [08-commandes.md](08-commandes.md).

## 1. Parcours

```
Commande reçue ──► tableau des commandes (temps réel)
   │ accepter ──► un ticket de préparation par poste (cuisine, bar…)
   │ refuser (motif)
   ▼
Écran du poste (KDS) : commencer ──► prêt (ligne par ligne ou ticket entier)
   ▼
Statut global déduit des lignes : en préparation → partiellement prête → prête
   ▼
Livraison par le serveur : Phase 6
```

Répartition des modules :
- `Ordering` porte les commandes, les lignes, les **tickets de préparation** (cahier §14.4) et toutes les transitions. Une action modifie dans **une seule transaction** la commande, ses lignes et ses tickets.
- `KitchenBar` porte l'**attribution du personnel aux postes** et la règle d'accès aux postes (contrat `StationAccess`), utilisée par l'API comme par les canaux temps réel.

## 2. Permissions ajoutées

| Clé | Autorise | Rôles système |
|---|---|---|
| `orders.accept` | Accepter ou refuser une commande reçue | Gérant, Responsable de salle |
| `orders.hold` | Mettre en attente et reprendre une commande | Gérant, Responsable de salle |
| `orders.prioritize` | Marquer une commande urgente ou normale | Gérant, Responsable de salle |
| `orders.cancel` | Annuler une commande acceptée | Gérant, Responsable de salle |
| `kds.operate` | Commencer et marquer prêtes les lignes des postes accessibles | Gérant, Cuisine, Bar |
| `kds.all_stations` | Accéder à tous les postes sans attribution | Gérant, Responsable de salle |

Le Propriétaire détient toutes les permissions. L'attribution des postes utilise la permission existante `team.manage`.

## 3. Règles

### Traitement des commandes (§7.2, §7.3)
- **R86** — **Accepter** : `submitted → accepted`, avec l'heure d'acceptation. Les lignes sont regroupées par poste : un **ticket de préparation par poste** (scénario 3). La commande du client reste une seule commande. Une ligne dont le poste a disparu va au poste par défaut. Sans aucun poste actif : `409 no_preparation_station`.
- **R87** — **Refuser** : `submitted → rejected`. Le **motif est obligatoire** (3 à 255 caractères) et **visible par le client**, ce que l'écran rappelle à la saisie. Les lignes passent à « annulée ».
- **R88** — **Mettre en attente** : depuis `accepted` ou `in_preparation`, avec un motif obligatoire. Tant que la commande est en attente, les postes ne peuvent plus agir dessus (`409 order_on_hold`). **Reprendre** rend le statut déduit des lignes, ou `accepted` si rien n'a commencé.
- **R89** — **Annuler** (scénario 13) : depuis `accepted`, `on_hold`, `in_preparation`, `partially_ready` ou `ready`. Le motif est obligatoire ; l'auteur et l'heure sont conservés dans l'historique. Les lignes non livrées et les tickets passent à « annulé ». Avant acceptation, on **refuse** (R87). Après le début de la livraison, l'annulation relève de la Phase 6 et de la finance (Phase 7).
- **R90** — **Priorité** : normale ou urgente. Un changement manuel exige un **motif** et est tracé avec l'auteur et l'heure dans le fil de la commande (§7.3 : « une priorité manuelle doit être tracée »). Impossible sur une commande terminée.
- **R91** — **Ordre d'affichage stable** (§7.3) : dans chaque colonne, les commandes urgentes d'abord, puis la plus ancienne en premier. Un retard est **signalé** (couleur, mention) mais ne réordonne rien en silence. Chaque carte affiche : numéro, heure de réception, temps écoulé, table et zone, nombre d'articles, remarques, statut, priorité et postes concernés.
- **R92** — Chaque action vérifie la permission, puis l'état courant **sous verrou** (`SELECT … FOR UPDATE`). Une transition interdite renvoie `409 order_transition_invalid` avec le statut actuel : deux employés qui acceptent en même temps ne créent pas deux fois les tickets (un index unique le garantit aussi). Chaque action incrémente la **version** de la commande, écrit l'historique et le journal d'événements.

### Préparation (KDS, §7.4)
- **R93** — Un ticket a pour statut `pending`, `in_preparation`, `ready` ou `cancelled`. Il est **prêt quand toutes ses lignes actives sont prêtes**.
- **R94** — **Commencer** un ticket : ses lignes en attente passent « en préparation », et la commande passe `in_preparation`.
- **R95** — **Prêt**, sur une ligne (traitement partiel) ou sur le ticket entier. Une ligne peut être marquée prête sans avoir été commencée. Le statut global est **déduit des lignes** (R80) : si le bar termine avant la cuisine, la commande est **partiellement prête** (scénario 4) ; quand tout est prêt, elle est **prête**. « Commencer » et « Prêt » sont **idempotents** : un double appui ou un nouvel essai après coupure ne change rien et ne produit pas d'erreur.
- **R96** — « Prête » n'est pas « livrée » : la livraison n'est confirmée que par le serveur (§7.2, Phase 6).

### Accès aux postes
- **R97** — L'écran d'un poste est accessible à qui détient `orders.view` **et** soit `kds.all_stations`, soit une **attribution** à ce poste. Agir exige en plus `kds.operate`. Un employé Cuisine attribué à la cuisine ne voit pas le bar. Cette règle s'applique à l'API comme aux canaux temps réel (§15.3).
- **R98** — Les attributions sont gérées avec `team.manage`, uniquement pour des membres actifs de l'établissement. Elles sont journalisées.

### Temps réel (§7.4, §8.1, §15.3)
- **R99** — Canaux privés, autorisés côté serveur :

  | Canal | Qui peut écouter |
  |---|---|
  | `establishment.{id}.orders` | Personnel ayant `orders.view` dans cet établissement |
  | `establishment.{id}.station.{posteId}` | Personnel ayant accès à ce poste (R97) |
  | `tracking.{commandeId}` | Détenteur du **jeton de suivi** de cette commande |

  **[Précision]** Le client écoute sa **commande** plutôt que sa session client (docs/01 §9). La page de suivi est le canal principal du client (§8.2), et un lien de suivi ouvert sur un autre appareil fonctionne aussi.
- **R100** — **Contenu minimal** : type d'événement, identifiant, statut et version. Aucun nom, téléphone ni motif ne transite par le canal. L'écran recharge l'état par l'API : **l'écran fait foi, pas la notification** (§8.1).
- **R101** — La diffusion part **après la validation de la transaction**. Une écriture annulée n'est jamais annoncée. Si le serveur temps réel est injoignable, l'opération métier réussit quand même. L'incident est journalisé et les écrans se resynchronisent (R102).
- **R102** — **Indicateur de connexion** toujours visible : « En direct », « Reconnexion… », ou « Hors ligne — dernières données à HH:MM ». À chaque connexion ou reconnexion, l'écran recharge tout par l'API (resynchronisation après coupure). En direct, une resynchronisation de sécurité a lieu chaque minute. Sans temps réel (non configuré ou bloqué par le réseau), l'écran s'actualise toutes les 15 secondes et l'annonce.
- **R103** — **Sons** : nouvelle commande sur le tableau, nouveau ticket sur un poste. Ils s'activent **écran par écran**, car le réglage dépend de l'appareil et de son emplacement. Le son est déverrouillé au premier geste, puisque les navigateurs bloquent la lecture automatique. Les notifications ne sont jamais le seul moyen de réception (§8.1).

### Retards (§7.6, scénario 18)
- **R104** — Seuils par établissement : avertissement `orders.late_warning_minutes` (10 min par défaut) et retard `orders.late_alert_minutes` (20 min par défaut, supérieur à l'avertissement). Ils sont comptés depuis la réception et s'appliquent tant que la commande n'est pas prête : `submitted`, `accepted`, `on_hold`, `in_preparation`, `partially_ready`.
- **R105** — Une **tâche planifiée** passe chaque minute. Elle signale chaque seuil **une seule fois** par commande (`late_warned_at`, `late_alerted_at`) : fil de la commande, journal d'événements et diffusion `OrderLate`. Les écrans affichent aussi le temps écoulé en continu.
- **R106** — Le client ne voit **aucun délai** (§7.6) : seulement le statut.

### Suivi client (§8.2)
- **R107** — La page de suivi se met à jour **en temps réel** quand la connexion le permet, et sinon toutes les 15 secondes. Elle affiche le statut **de chaque ligne** (scénario 5 préparé) et, en cas de refus ou d'annulation, le motif indiqué par l'établissement.

### Fil de la commande
- **R108** — `order_status_history` devient le **fil de la commande**, en ajout seul. Chaque entrée a un type : changement de statut, changement de priorité (avant et après), avertissement de retard ou retard. Chacune porte l'auteur (client, employé ou système), l'heure et le motif éventuel.

## 4. Paramètres d'établissement introduits (§19)

| Clé | Valeurs | Défaut | Permission |
|---|---|---|---|
| `orders.late_warning_minutes` | 1 à 240 | 10 | `establishment.update` |
| `orders.late_alert_minutes` | 2 à 480, supérieur à l'avertissement | 20 | `establishment.update` |

## 5. Événements diffusés (§15.3)

| Événement | Déclencheur | Canaux |
|---|---|---|
| `OrderSubmitted` | commande reçue | commandes |
| `OrderAccepted` | acceptation, tickets créés | commandes, postes concernés |
| `OrderStatusChanged` | refus, mise en attente, reprise, annulation | commandes, postes concernés |
| `OrderItemStatusChanged` | commencer, ligne ou ticket prêt | commandes, postes concernés |
| `OrderPriorityChanged` | priorité manuelle | commandes, postes concernés |
| `OrderLate` | seuil de retard (tâche planifiée) | commandes, postes concernés |

Contenu : `{order_id, status, version}`. Le canal de suivi reçoit seulement `OrderStatusChanged`, avec `{status, version}`, à chaque changement visible du client (statut ou lignes). Dans le journal `sync_events`, les faits sont plus fins : `OrderAccepted`, `OrderRejected`, `OrderPutOnHold`, `OrderResumed`, `OrderCancelled`, `PreparationStarted`, `OrderItemsReady`, `OrderPriorityChanged`, `OrderLate`.

**[Précision]** Les tickets n'ont pas d'événements `PreparationTicketCreated` ou `PreparationTicketUpdated` distincts (§15.3 : « événements possibles »). Le poste reçoit `OrderAccepted` puis `OrderItemStatusChanged`, et recharge ses tickets. Le ticket ne copie pas la priorité : il lit celle de la commande, ce qui évite toute divergence.

## 6. API (Phase 5)

| Méthode et chemin | Accès | Rôle |
|---|---|---|
| `GET /establishments/{e}/orders/board` | `orders.view` | Tableau : commandes en cours (toutes journées), dernières terminées, heure du serveur, seuils |
| `POST /establishments/{e}/orders/{id}/accept` | `orders.accept` | Accepter (R86) ; `409 no_preparation_station` sans poste actif |
| `POST /establishments/{e}/orders/{id}/reject` | `orders.accept` | Refuser, `reason` obligatoire (R87) |
| `POST /establishments/{e}/orders/{id}/hold` · `…/resume` | `orders.hold` | Mettre en attente (`reason`) ou reprendre (R88) |
| `POST /establishments/{e}/orders/{id}/cancel` | `orders.cancel` | Annuler, `reason` obligatoire (R89) |
| `PUT /establishments/{e}/orders/{id}/priority` | `orders.prioritize` | `priority` (`normal` ou `urgent`) et `reason` (R90) ; `409 order_finished` |
| `GET /establishments/{e}/kds/stations` | `orders.view` | Postes accessibles ; avec `team.manage`, membres attribués et liste des membres actifs |
| `PUT /establishments/{e}/kds/stations/{poste}/members` | `team.manage` | Remplacer le personnel attribué (`user_ids`) ; `422 station_member_invalid` |
| `GET /establishments/{e}/kds/stations/{poste}/tickets` | accès au poste (R97) | Tickets à préparer et en préparation, historique récent (3 h) |
| `POST /establishments/{e}/kds/tickets/{ticket}/start` · `…/ready` | `kds.operate` + accès au poste | Commencer, tout marquer prêt ; `409 order_on_hold` |
| `POST /establishments/{e}/kds/tickets/{ticket}/items/{ligne}/ready` | `kds.operate` + accès au poste | Une ligne prête ; `409 item_cancelled` |
| `POST /broadcasting/auth` | session du personnel | Autorisation des canaux `establishment.*` (R99) |
| `POST /public/orders/{jeton}/realtime-auth` | jeton de suivi | Autorisation du canal `tracking.{commande}` ; `503 realtime_unavailable` si Reverb n'est pas configuré |

Toutes les décisions renvoient le détail à jour de la commande. Le détail comporte désormais la priorité, le niveau de retard, la version, les tickets, les postes concernés et le fil complet, avec le nom de l'auteur.

## 7. Interfaces

**Pro** :
- **Commandes** : tableau en quatre colonnes (à accepter, en préparation, prêtes, terminées récemment), indicateur de connexion, son activable, filtres par zone et par poste. Chaque carte affiche numéro, table et zone, heure, temps écoulé, nombre d'articles, remarques, statut, priorité, retard et postes concernés. Le bouton « Accepter » est sur la carte ; les autres décisions sont dans le détail, avec un motif quand il est requis. L'historique par journée et les règles, dont les seuils de retard, sont sur une page séparée.
- **Postes** : liste des postes accessibles, attribution du personnel (`team.manage`), puis écran du poste (KDS). Il comporte trois colonnes (à préparer, en préparation, terminés récemment), un chronomètre par ticket, des notes en évidence, « Commencer », « Prête » par ligne, « Tout est prêt », un bandeau « En attente » ou « Annulée », le plein écran, des filtres par zone et urgentes seulement, et un son activable.

**Client** : la page de suivi est en direct, affiche le statut de chaque ligne et, en cas de refus ou d'annulation, le motif de l'établissement.

## 8. Tests

- Pest, `tests/Feature/Ordering/OrderDecisionsTest.php` :
  - acceptation et tickets par poste (scénario 3), poste désactivé, double acceptation ;
  - permissions par action, refus avec motif visible, annulation avec auteur et heure (scénario 13) ;
  - attente et reprise, priorité tracée, ordre du tableau, commande de la veille ;
  - diffusion après validation avec contenu minimal, aucune annonce si la transaction échoue, isolation.
- Pest, `tests/Feature/Ordering/PreparationTest.php` : bar prêt avant la cuisine (scénario 4), ligne prête seule, actions idempotentes, accès par attribution, consultation seule, contenu du ticket, ligne annulée.
- Pest, `tests/Feature/Ordering/LateOrdersTest.php` : scénario 18 (chaque seuil une seule fois), seuils propres à l'établissement, commandes prêtes ignorées, validation des seuils, planification chaque minute.
- Pest, `tests/Feature/Realtime/ChannelAuthorizationTest.php` : canal des commandes (permission, autre établissement), canal d'un poste (attribution), visiteur, canal de suivi par jeton, temps réel non configuré, configuration transmise sans secret.
- Pest, `tests/Feature/KitchenBar/StationAssignmentTest.php` ; nouvelles routes dans `IsolationTest`.
- Vitest : `shared/realtime.spec.ts` (configuration, indicateur, délais), `pro/operations.spec.ts` (temps écoulé, retard, colonnes, ordre, nouveautés).
- Playwright, `tests/e2e/phase5-operations.spec.ts`, en tablette, avec un vrai serveur Reverb :
  - la commande du téléphone apparaît sur le tableau **sans rechargement** ; chaque poste ne reçoit que ses lignes ; le bar termine avant la cuisine ; le client suit chaque étape en direct ;
  - une tablette de poste perd le réseau, l'annonce, puis se resynchronise au retour et affiche l'annulation faite entre-temps, motif et auteur compris.

## 9. Limites connues (à traiter dans les phases indiquées)

- **Livraison** : « Prête » est le dernier état atteint ici. La prise en charge, la confirmation de livraison et l'article manquant arrivent en Phase 6 (§7.5).
- **Pas d'annulation de ligne seule** ni de retour en arrière après « Prête » (erreur de manipulation) : le gérant annule la commande, avec un motif. La modification historisée d'une commande sera traitée avec la salle (Phase 6).
- **Acceptation automatique** (docs/01 §7.2, paramètre §19) : non proposée ; l'acceptation est manuelle.
- **Filtre « type »** du KDS (§7.4) : seules les commandes à table existent pour l'instant. Le KDS filtre par zone et par priorité.
- **Sons** : un carillon synthétisé, activé écran par écran sur l'appareil. Pas encore de choix du son ni de réglage par établissement.
- **Notifications push** (§8.1, §8.2) : non disponibles ; l'écran reste la source de vérité.
- **Délais estimés** (§7.6, version ultérieure) : aucun délai n'est annoncé au client.
- **Mise à l'échelle de Reverb** (plusieurs serveurs, Redis) : non configurée ; un seul serveur Reverb (Phase 11 : dimensionnement).
