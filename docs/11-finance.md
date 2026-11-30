# 11 — Finance : additions, paiements, caisse, rapports

> Phase 7 (cahier §4.3, §9.1 à §9.5, §11.1, §14.6, §17, §19, §25.7, §25.8 ; scénarios 14 et 15 ; écarts E6 et E10).
> Règles numérotées à la suite de [10-salle-livraison.md](10-salle-livraison.md).

## 1. Principes (§9.1)

Commande, addition, paiement, remboursement, mouvement de caisse et taxe sont **séparés** :

```
Commandes (Ordering) ──< liaison invoice_orders >── Addition (Billing) ──< Paiements ──< Remboursements
                                                                              │
                                                          Session de caisse (CashRegister) ──< Mouvements
```

- Une commande n'est **jamais** considérée payée parce qu'elle est servie (§9.1). Le statut de paiement est porté par l'addition.
- Modules : `Billing` (additions, paiements, remboursements), `CashRegister` (caisse), `Analytics` (rapports, tableau de bord). Chacun lit les autres par leurs contrats.
- Montants en entiers, dans l'unité mineure de la devise de l'établissement. Aucun flottant.
- Le **paiement en ligne et le Mobile Money intégré ne sont pas disponibles** : aucun fournisseur n'est choisi (§9.2). Le « Mobile Money » ci-dessous est un paiement reçu hors application, enregistré à la main avec sa référence.

## 2. Permissions ajoutées

| Clé | Autorise | Rôles système |
|---|---|---|
| `billing.view` | Voir les additions, les soldes et les paiements | Gérant, Responsable de salle, Serveur, Caissier, Auditeur |
| `payments.record` | Préparer une addition et enregistrer un paiement | Gérant, Responsable de salle, Caissier |
| `payments.correct` | Annuler un paiement, rembourser, clôturer une table avec un solde restant | Gérant |
| `cash.operate` | Ouvrir et clôturer la caisse, enregistrer un mouvement | Gérant, Caissier |
| `reports.view` | Rapports et tableau de bord financier | Gérant, Auditeur |

Le Propriétaire détient toutes les permissions.

## 3. Règles

### Additions (§4.3, §9.3 ; E6)
- **R128** — Mode d'addition de l'établissement (`billing.mode`, §19) :
  - `per_order` : une addition par commande ;
  - `per_table` (défaut) : une addition par session de table, regroupant ses commandes (table de liaison `invoice_orders`) ;
  - `shared` : comme `per_table`, et l'écran propose de **répartir** le montant entre plusieurs payeurs ; chaque paiement porte alors le nom du payeur.

  Le mode s'applique aux nouvelles additions ; une addition existante garde ses commandes.
- **R129** — Une addition se prépare à la demande (« Préparer l'addition »). Il y a **une seule addition ouverte** par commande (`per_order`) ou par session de table (`per_table`, `shared`) : la redemander renvoie la même. Chaque préparation **rattache** les commandes facturables encore non facturées de la session.
- **R130** — Commandes **facturables** : acceptées ou plus avancées, ni refusées, ni annulées, ni **de test** (R78). Une commande « reçue » non acceptée n'est pas encore facturable. Une commande n'est rattachée qu'à une seule addition.
- **R131** — Montants de l'addition :
  - montant dû = somme des totaux de ses commandes **non annulées**, recalculée tant que l'addition est ouverte. Une commande annulée après coup ne compte plus ;
  - payé = somme des paiements confirmés − somme des remboursements ;
  - **solde** = montant dû − payé.
- **R132** — Une addition est `open` tant que le solde est positif, puis `paid` quand il atteint zéro. Ses montants sont alors **figés**, et ses commandes servies passent « clôturées » (`closed`, docs/01 §7.2). Une addition à solde négatif (commande annulée après paiement) est signalée « à rembourser ». Une addition sans commande ni paiement peut être annulée (`void`). Les additions ne sont jamais supprimées.
- **R133** — Numéro d'addition : unique par établissement, attribué à la préparation (`F-2026-000001`), de façon atomique. **[À valider par pays]** Ce numéro n'est pas une facture fiscale : les exigences de facturation varient selon le pays (§17, §25.13).

### Paiements (§9.2 à §9.4 ; scénario 14)
- **R134** — Un paiement enregistre :
  - le montant (strictement positif) ;
  - le mode : `cash` (espèces), `card` (carte au terminal), `mobile_money` (reçu hors application), `other` ;
  - une référence facultative (obligatoire pour `mobile_money` et `card`) ;
  - un pourboire facultatif ;
  - le nom du payeur, facultatif ;
  - l'encaisseur et la date.
- **R135** — **Idempotence** : chaque paiement porte une clé (en-tête `Idempotency-Key`, UUID), créée à l'ouverture du formulaire et réutilisée à chaque nouvel essai. Même clé et même contenu : le **même paiement** est renvoyé. Même clé et contenu différent : `409 idempotency_conflict`. Une contrainte unique en base le garantit même pour des envois simultanés. Un paiement envoyé deux fois n'est donc compté qu'une fois (scénario 14).
- **R136** — **Trop-perçu refusé** : sous verrou de l'addition, un paiement ne peut pas dépasser le solde (`422 payment_exceeds_balance`). Le **pourboire** est un champ séparé : il n'entre pas dans le solde et il est rapporté à part. Un paiement en espèces plus important que le solde se règle en **rendant la monnaie**. L'écran calcule la monnaie à rendre ; seul le montant dû est enregistré.
- **R137** — Un paiement **en espèces** exige une **caisse ouverte** (`409 cash_session_required`) : il y crée un mouvement d'entrée (montant + pourboire). Les autres modes sont rattachés à la caisse ouverte, s'il y en a une, pour le rapport par moyen de paiement.
- **R138** — Un paiement confirmé **n'est jamais supprimé** (§9.4) :
  - **Annuler** (`payments.correct`) corrige une saisie erronée : un motif est obligatoire, et l'auteur et l'heure sont conservés. Le solde est restauré. En espèces, un mouvement de sortie est créé dans la caisse ouverte.
  - **Rembourser** (`payments.correct`) rend de l'argent réellement reçu : montant au plus égal au paiement, moins ce qui a déjà été remboursé, avec un motif obligatoire. En espèces, il crée un mouvement de sortie.
  - Les deux sont journalisés (audit) et diffusés.

### Caisse (§9.4 ; scénario 15)
- **R139** — Une seule caisse par établissement, **une seule session ouverte** à la fois, garantie en base. L'ouverture enregistre le **fond initial**, l'auteur et l'heure.
- **R140** — Mouvements :
  - automatiques : encaissement (entrée), annulation et remboursement en espèces (sortie) ;
  - manuels (`cash.operate`) : apport (entrée), dépense autorisée et retrait (sortie), avec un motif obligatoire.

  Un mouvement n'est jamais modifié ni supprimé : une erreur se corrige par un mouvement inverse, motivé.
- **R141** — **Clôture** : le caissier saisit le montant **compté**. Le système calcule le montant **attendu** = fond initial + entrées − sorties, puis enregistre l'**écart** (compté − attendu), le tout figé. Un écart non nul exige un commentaire (scénario 15). Une session clôturée ne reçoit plus rien ; le paiement en espèces suivant demande une nouvelle ouverture.
- **R142** — Le rapport de session détaille le fond, les entrées et sorties par type, les paiements par mode (nombre et montant), les pourboires, l'attendu, le compté et l'écart. Le journal liste chaque opération.

### Clôture de table (§5.3)
- **R143** — Clôturer une session de table dont une addition a un **solde restant** est refusé (`409 session_has_unpaid_balance`). Avec `payments.correct`, on peut clôturer en **laissant le solde** (§9.3), avec un motif obligatoire. L'addition reste ouverte et comptée dans le « restant dû », et l'action est journalisée. Une session dont des commandes facturables ne sont rattachées à aucune addition est traitée de la même manière.

### Indicateurs (§9.5, §11.1 ; E10)
- **R144** — Définitions, sur une **période de journées d'exploitation** (R76), toujours **hors commandes de test** :

  | Indicateur | Définition |
  |---|---|
  | Commandes créées | Nombre et montant des commandes reçues (tous statuts) |
  | Commandes refusées / annulées | Nombre et montant des commandes `rejected` / `cancelled` |
  | Commandes servies | Commandes `delivered` ou `closed` |
  | Commandes clôturées | Commandes `closed` (servies et payées, R132) |
  | **CA brut** | Somme des totaux des commandes facturables (R130) de la période, taxes comprises |
  | Taxes | Somme des taxes de ces commandes |
  | Remises | Somme des remises de ces commandes (0 : pas de remise dans cette version) |
  | **CA net** | CA brut − taxes − remises, soit le chiffre d'affaires hors taxes |
  | **Encaissé** | Paiements confirmés **reçus** pendant la période (date du paiement), moins les remboursements faits pendant la période, **pourboires exclus** |
  | Pourboires | Somme des pourboires des paiements confirmés reçus pendant la période |
  | **Restant dû** | À l'instant du rapport : soldes positifs des additions ouvertes, plus les commandes facturables non encore rattachées à une addition |
  | Panier moyen | CA brut ÷ nombre de commandes facturables (0 s'il n'y en a pas) |
  | Ventes par produit et par catégorie | Quantités et montants des lignes non annulées des commandes facturables, par nom figé du produit et par catégorie actuelle du produit (« Produit supprimé » sinon) |
  | Répartition des paiements | Encaissé par mode |
  | Annulations et remboursements | Nombre et montant des paiements annulés et des remboursements de la période |
  | Écarts de caisse | Sessions de caisse clôturées pendant la période, avec leur écart |

  « Encaissé » et « CA brut » ne coïncident pas forcément : une commande de la veille peut être payée aujourd'hui. Les deux sont présentés côte à côte, sans compensation silencieuse.
- **R145** — **Tableau de bord** (§11.1), sur des données réelles de la journée d'exploitation :
  - commandes à accepter, en préparation, prêtes, servies ;
  - commandes en retard ;
  - tables occupées ;
  - ventes et encaissements du jour, restant dû ;
  - les 5 produits et catégories les plus vendus ;
  - activité par poste (tickets, temps moyen de préparation) et par serveur (livraisons) ;
  - état de connexion.

  Les alertes de stock arrivent en Phase 9 et sont affichées comme non disponibles.

## 4. Paramètres d'établissement introduits (§19)

| Clé | Valeurs | Défaut | Permission |
|---|---|---|---|
| `billing.mode` | `per_order`, `per_table`, `shared` | `per_table` | `establishment.update` |

## 5. Événements (§15.3)

Diffusés sur le canal de la salle (`establishment.{id}.floor`), après validation, avec un contenu minimal (`invoice_id`, statut, version) : `InvoicePrepared`, `PaymentRecorded`, `InvoicePaid`, `PaymentVoided`, `PaymentRefunded`, `InvoiceVoided`, `InvoiceBalanceLeft` et `CashSessionUpdated`. Chacun est aussi écrit dans le journal `sync_events`. Une commande servie **et** payée passe `closed` (`OrderStatusChanged`).

## 6. API (Phase 7)

| Méthode et chemin | Accès | Rôle |
|---|---|---|
| `GET /establishments/{e}/invoices` | `billing.view` | Écran de caisse : tables à facturer, additions ouvertes, dernières réglées ; mode d'addition et droits |
| `POST /establishments/{e}/invoices` | `payments.record` | Préparer l'addition : `table_session_id` (modes regroupé et partagé) ou `order_id` (par commande). `201` à la création, `200` si elle existe ; `422 nothing_to_bill`, `invoice_order_required` |
| `GET /establishments/{e}/invoices/{id}` | `billing.view` | Détail : commandes, montants, paiements, remboursements |
| `POST …/invoices/{id}/payments` | `payments.record`, en-tête `Idempotency-Key` | Paiement : `amount`, `method`, `reference`, `tip`, `payer_label`. `201`, ou `200` pour un renvoi. Erreurs : `409 idempotency_conflict`, `422 payment_exceeds_balance`, `409 cash_session_required`, `409 invoice_not_open` |
| `POST …/invoices/{id}/settle` · `…/void` | `payments.record` · `payments.correct` | Régler une addition à solde nul ; annuler une addition vide |
| `POST …/payments/{id}/void` | `payments.correct` | Annuler, `reason` obligatoire ; `409 invoice_closed` |
| `POST …/payments/{id}/refunds` | `payments.correct` | Rembourser : `amount`, `reason`. Erreurs : `422 refund_exceeds_payment`, `409 refund_not_allowed` |
| `GET …/cash/current` · `GET …/cash/sessions` · `GET …/cash/sessions/{id}` | `billing.view` | Session ouverte et son rapport ; historique ; rapport d'une session |
| `POST …/cash/sessions` | `cash.operate` | Ouvrir, `opening_amount` ; `409 cash_session_already_open` |
| `POST …/cash/movements` | `cash.operate` | Apport, dépense ou retrait : `type`, `amount`, `reason` |
| `POST …/cash/sessions/{id}/close` | `cash.operate` | Clôturer : `counted_amount`, `note` (obligatoire en cas d'écart, `422 cash_discrepancy_note_required`) |
| `GET …/reports/summary?from=&to=` | `reports.view` | Indicateurs de R144 sur des journées d'exploitation (un an au plus) |
| `GET …/dashboard?business_date=` | `reports.view` | Tableau de bord de R145 |
| `POST …/table-sessions/{id}/close` | `tables.operate` ; `payments.correct` pour `leave_balance_reason` | `409 session_has_unpaid_balance` (R143) |

Les montants s'envoient en décimal (« 12500 », « 12,50 »), sans arrondi silencieux, et reviennent sous la forme `{amount, currency, decimal}`.

## 7. Interfaces

**Pro** :
- **Caisse** (`billing.view`) :
  - session de caisse : ouverture avec fond, montant attendu en direct, paiements par mode, apport, dépense ou retrait motivé, clôture avec montant compté, écart et explication, journal des opérations ;
  - tables à facturer et « Préparer l'addition », par table ou par commande selon le mode ;
  - additions ouvertes et dernières réglées.
  - Dans le détail d'une addition :
    - les commandes (une commande annulée est barrée et non comptée) ;
    - le dû, les taxes, le payé et le solde ;
    - l'encaissement : mode, référence, pourboire, payeur, monnaie à rendre pour les espèces et répartition entre payeurs en mode partagé ;
    - si le serveur ne répond pas, l'écran dit que le paiement n'a **pas** été enregistré et propose de réessayer avec la même clé ;
    - les paiements, avec « Annuler » et « Rembourser » motivés.
- **Rapports** (`reports.view`) : période en journées d'exploitation ; CA brut, CA net, encaissé et restant dû, avec leur définition ; commandes par statut ; paiements par mode, remboursements et annulations ; ventes par produit et par catégorie ; écarts de caisse.
- **Vue d'ensemble** : tableau de bord du jour (R145), actualisé chaque minute, ce qui est annoncé.
- **Règles** : mode d'addition. **Salle** : clôturer une table avec un solde demande un motif (`payments.correct`).

## 8. Tests

- Pest, `tests/Feature/Billing/InvoiceTest.php` : regroupement par table et ajout d'une commande acceptée ensuite ; mode par commande ; commandes de test et refusées non facturées ; commande annulée non comptée, puis addition vide annulée ; permissions ; clôture de table refusée avec un solde, puis acceptée avec un motif (R143).
- Pest, `tests/Feature/Billing/PaymentTest.php` :
  - scénario 14 : la même clé ne compte qu'une fois, une clé réutilisée avec un autre contenu est refusée, l'en-tête est obligatoire ;
  - paiements partiels par payeur, puis addition réglée et commande clôturée une fois servie ;
  - trop-perçu refusé et pourboire à part ; caisse ouverte exigée pour les espèces ; référence exigée ;
  - annulation motivée sans suppression ; remboursement plafonné ; remboursement du trop-perçu après une annulation.
- Pest, `tests/Feature/CashRegister/CashSessionTest.php` : scénario 15 (attendu, écart et explication), une seule caisse ouverte, mouvements validés et non modifiables, permissions.
- Pest, `tests/Feature/Analytics/ReportTest.php` : chaque indicateur de R144 sur une journée type, commandes de test exclues, tableau de bord (R145), permissions et période.
- Vitest, `resources/js/pro/finance.spec.ts` : saisie décimale exacte, répartition entre payeurs sans perte d'unité, monnaie à rendre.
- Playwright, `tests/e2e/phase7-finance.spec.ts`, en tablette :
  - ouverture de caisse, addition de la table, monnaie à rendre ;
  - **réponse perdue puis double appui : un seul paiement** (scénario 14) ;
  - clôture avec écart expliqué (scénario 15) ;
  - rapport et tableau de bord sur les vrais montants.

## 9. Limites connues (à traiter dans les phases indiquées)

- **Remises et frais de service** : aucune remise ni frais de service ne s'appliquent encore. Les champs existent et valent 0 ; la gestion arrivera après validation des règles (§19).
- **Facture fiscale** : le numéro d'addition n'est pas une facture légale. Les exigences dépendent du pays pilote (D2, §25.13), qui reste à confirmer.
- **Paiement en ligne et Mobile Money intégré** : non disponibles, faute de prestataire choisi (§9.2) ; seul l'enregistrement manuel existe.
- **Une seule caisse** par établissement (pas de plusieurs tiroirs ni de caisse par employé).
- **Répartition d'une addition par article** : la répartition entre payeurs se fait par montant, pas par plat.
- **Tableau de bord** : filtres par date seulement. Filtres par espace, poste ou statut, et vue consolidée de plusieurs établissements (V2) : à venir. Alertes de stock en Phase 9.
- **Impression** des additions et tickets de caisse : V1.1 (§3.2).
- **Contrat OpenAPI** : Scramble ne peut pas évaluer hors requête les règles de montant, qui dépendent de la devise de l'établissement. Il émet un avertissement par champ concerné, et ces champs sont décrits comme de simples chaînes. Les montants restent validés côté serveur.

