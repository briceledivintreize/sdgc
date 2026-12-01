# 02 — Blocages techniques, décisions à prendre et risques

> Phase 0 — livrable 3/5 (cahier §0.2, §25) · 29/11/2026

## 1. Blocages techniques actuels

| # | Blocage | Impact | Levée |
|---|---|---|---|
| B1 | **WSL2 non installé**, donc le moteur Docker Desktop ne peut pas démarrer | Pas de conteneurs en local | Option B de D1 : `wsl --install` (droits administrateur + redémarrage) |
| B2 | **Composer absent** | Impossible de créer le projet Laravel | `winget install Composer.Composer`, ou Composer dans un conteneur (option B) |
| B3 | **PostgreSQL absent** ; `pdo_pgsql` désactivé dans `php.ini` (les DLL sont présentes) | Pas de base de données | Option A : installer PostgreSQL 18 et décommenter `extension=pdo_pgsql` et `extension=pgsql`. Option B : conteneur |
| B4 | **8 Go de RAM** (1,2 Go libres) et **15 Go de disque** libres | Une pile 100 % Docker sera lente ; risque de saturation du disque | Choisir l'option A de D1 ; n'installer que Chromium pour Playwright ; libérer de l'espace disque |
| B5 | Projet situé dans `Downloads`, sans Git | Risque de perte ; aucun historique | Déplacer vers `C:\dev\sgdc` (ou équivalent) puis `git init` |
| B6 | **HTTPS requis pour tester sur un vrai téléphone** : les service workers (PWA) n'existent que sur `localhost` ou en HTTPS | Le parcours QR et le mode PWA ne sont pas testables sur mobile en LAN | Autorité de certification locale (mkcert ou Caddy) installée sur le téléphone de test, **ou** tunnel HTTPS (service externe, à valider) |
| B7 | Aucun dépôt distant connu | Pas de CI possible | Décision D3 |

Aucun de ces blocages ne remet en cause l'architecture. Tous se lèvent par une installation ou une décision.

## 2. Décisions à prendre

Les décisions **D1 à D3 bloquent le démarrage du code** de la Phase 0. Les autres peuvent attendre la phase indiquée : une valeur par défaut est proposée et sera appliquée sans réponse contraire.

### D1 — Environnement de développement (bloquant)

| | Option A — natif hybride (**recommandée**) | Option B — 100 % Docker |
|---|---|---|
| Installation | Composer + PostgreSQL 18 natifs, activation de `pdo_pgsql` ; PHP 8.4 et Node 24 déjà présents | WSL2 + Docker Desktop ; tout en conteneurs |
| RAM consommée | ~0,5 Go | ~3 à 4 Go (VM WSL2 comprise) |
| Disque | ~1 Go | ~5 Go et plus |
| Redis en local | Non nécessaire : files et cache sur le driver `database` en développement | Conteneur Redis |
| Fidélité à la production | Moyenne (Windows ≠ Linux) | Élevée |
| Compensation | La CI exécute les tests dans l'image Docker Linux de production, ce qui garantit la conformité | — |

Dans les deux cas, l'image Docker de production est construite et testée **en CI** (§13.2 : Docker, VPS Linux).

### D2 — Pays pilote, devise et fiscalité (avant la Phase 3)

- Pays et devise de l'établissement pilote (par exemple XAF ou XOF : 0 décimale).
- Prix affichés **TTC** (taxes incluses, défaut proposé) ou HT.
- Taux de taxes applicables, et frais de service éventuels.

Le cahier rappelle que les règles légales et fiscales doivent être validées par pays (§17, §25.13). Elles resteront des données administrables.

**Application en Phase 3 (30/11/2026), sans réponse reçue** :
- la valeur par défaut annoncée s'applique : **prix TTC**, réglable par établissement (`pricing.prices_include_tax`) ;
- aucun taux n'est préchargé : chaque établissement saisit les siens.

**Décision du 30/11/2026** :
- pays pilote : **Togo**, devise **XOF** (franc CFA UEMOA, sans décimale), fuseau `Africa/Lome`, téléphones `+228` ;
- prix affichés **TTC** (défaut conservé) ;
- **aucun frais de service** ;
- la plateforme doit accepter **tous les pays d'Afrique de l'Ouest** : Bénin, Burkina Faso, Cap-Vert, Côte d'Ivoire, Gambie, Ghana, Guinée, Guinée-Bissau, Liberia, Mali, Mauritanie, Niger, Nigeria, Sénégal, Sierra Leone, Togo.

**Mise en œuvre (01/12/2026)** :
- 5 devises ajoutées : CVE, GMD, LRD, MRU et SLE, à 2 décimales ISO 4217 (XOF, GNF, NGN et GHS existaient) ;
- champ **pays** facultatif sur l'établissement (`establishments.country`, liste fermée `App\Support\Geo\Country`). Le choisir préremplit devise et fuseau horaire, qui restent modifiables ;
- exemples de téléphone au format togolais (`+228 90 12 34 56`).

Tests : `tests/Feature/Establishments/CountryTest.php`, `resources/js/shared/countries.spec.ts`, `tests/e2e/decisions-pays.spec.ts`.

Les **taux de taxes** restent saisis par chaque établissement : la TVA togolaise (18 % au taux normal, à notre connaissance) est à **confirmer par le comptable** de l'établissement pilote avant sa saisie.

### D3 — Hébergement Git, domaine et VPS (avant la fin de la Phase 0)

- Forge Git : **décidé le 29/11/2026 → GitHub, dépôt `briceledivintreize/sdgc` (public)**, CI GitHub Actions. Le dépôt étant public, rien de personnel ni de secret ne doit y figurer (§0.1 r.6).
- Nom de domaine de production et de staging. Facultatif pour démarrer.
- VPS : le cahier évoque Hostinger (§23.1). À dimensionner avant la Phase 11. Aucun impact sur le code.

### D4 — Règles opérationnelles par défaut (avant la Phase 4)

| Question | Défaut proposé |
|---|---|
| Acceptation des commandes | **Manuelle**, avec option d'acceptation automatique par établissement |
| Qui accepte ? | Les rôles ayant `orders.accept` : Gérant, Responsable de salle, Caissier |
| Nom / téléphone du client | Facultatifs (paramétrable, §4.5) |
| Format du numéro de commande | Numéro du jour sur 3 chiffres (`042`), remis à zéro à l'heure de bascule de la journée |
| Heure de bascule de la journée | 05:00 |
| Définition de `CLOSED` | Livrée **et** solde nul, ou session de table clôturée |
| Libération de la table | Action explicite du personnel (§5.2) |

### D5 — Demande d'addition côté client (Phase 6)

Le cahier place « Demande d'addition » en V1.1 (§3.2), mais le scénario 12 et la Phase 6 (« demandes d'assistance ») la mentionnent. **Proposition** : un mécanisme unique `service_requests` en Phase 6, avec deux types, « appeler un serveur » et « demander l'addition ». Le coût supplémentaire est quasi nul et le scénario 12 est couvert. Le paiement en ligne reste exclu.

### D6 — Abonnements SaaS (avant la Phase 11)

Le module 20 (abonnements, §3.1, §11.3) ne figure ni dans le MVP ni dans les phases du §22.

**Révision du 29/11/2026** : les tables `plans` et `establishment_features` ne sont **pas** créées en Phase 1. Aucune fonctionnalité ne les utiliserait encore, et le cahier demande de ne pas construire par anticipation (§0.1 r.7). Elles seront créées avec la première fonctionnalité soumise à abonnement (stocks, Phase 9) ou avec l'administration SaaS. Conforme au §2.2 : grille administrable, pas de commission par commande.

### D7 — Conservation et anonymisation des données (avant le pilote)

Le cahier exige « politique de conservation des données » et « suppression/anonymisation selon les obligations applicables » (§17). Les durées dépendent du pays du pilote (D2) : obligations comptables pour les additions et paiements, protection des données pour les clients.

Questions :
- durée de conservation des **données des clients** (nom et téléphone facultatifs, remarques, messages du chat, sessions client) ;
- durée de conservation des **pièces financières** (obligation comptable locale) ;
- **anonymisation** (les montants restent, les données personnelles disparaissent) ou suppression ;
- traitement d'une **demande d'effacement** d'un client.

**Défaut proposé** : anonymiser les données personnelles des clients 90 jours après la fin de la commande, conserver les pièces financières anonymisées 10 ans, et purger les sessions client expirées après 30 jours. Rien n'est appliqué sans confirmation, car une suppression est irréversible (§0.1). Le mécanisme sera une tâche planifiée et testée.

**Décision du 30/11/2026** : le défaut proposé est **retenu**.
- Données personnelles des clients (nom, téléphone, remarques, messages du chat) : **anonymisées 90 jours** après la fin de la commande.
- Pièces financières (commandes, additions, paiements, caisse) : **conservées 10 ans**, sans donnée personnelle.
- Sessions client expirées : **purgées après 30 jours**.

**Mise en œuvre (01/12/2026)** : règles R185 à R190 dans [15-donnees-personnelles.md](15-donnees-personnelles.md). Tâche quotidienne `sgdc:data:retention`, journalisée, avec simulation (`--dry-run`) ; testée par `tests/Feature/Operations/DataRetentionTest.php`. Les durées restent à confirmer au regard du droit togolais de la protection des données avant le pilote.

## 3. Écarts et imprécisions relevés dans le cahier

Le cahier fait foi. Ces points n'en contredisent pas l'esprit : ils demandent une précision d'implémentation. Leur traitement est détaillé dans [01-architecture.md](01-architecture.md).

| # | Constat | Traitement proposé |
|---|---|---|
| E1 | `DRAFT` (§7.1) alors qu'une commande ne doit exister qu'après persistance (§25.2) | `DRAFT` = panier côté client uniquement |
| E2 | Routes `/orders/{id}/start` et `/ready` (§15.2) au niveau commande, alors que le KDS traite des lignes et des tickets (§7.4) | Routes complémentaires sur les tickets et les lignes |
| E3 | Livraison partielle (scénario 5), mais `delivery_assignments` ne porte pas sur des lignes | Nouvelle table `delivery_assignment_items` |
| E4 | Route `assistance-request` (§15.2) sans table associée au §14 | Nouvelle table `service_requests` |
| E5 | « Inviter son équipe » (livrable de la Phase 1) sans table | Nouvelle table `invitations` |
| E6 | Addition regroupée par table : `invoices` ne référence qu'une commande ou une session | Nouvelle table `invoice_orders` |
| E7 | Versionnage du menu exigé (§12.4) mais non modélisé | `establishments.catalog_version` + `orders.catalog_version` ; historique des prix via `audit_logs` |
| E8 | Tables enfants sans `establishment_id` | Ajout du champ + clés étrangères composites |
| E9 | Réservations, impression des tickets et notifications push (V1.1) absentes des phases du §22 | À planifier après la validation du pilote MVP |
| E10 | « CA net selon la définition retenue » (§9.5) | Formules définies et documentées en Phase 7, avant les rapports |
| E11 | Commandes après minuit (boîtes de nuit, lounges) | Heure de bascule de la journée d'exploitation |

## 4. Registre des risques (§25 et risques projet)

| # | Risque | Mesure | Phase |
|---|---|---|---|
| R1 | Mauvais rattachement de table (§25.1) | Jeton opaque haché ; table tirée de la session serveur ; affichage de la table avant commande ; tests | 2 |
| R2 | Commandes fantômes (§25.2) | Confirmation affichée uniquement après le commit ; `DRAFT` reste côté client | 4 |
| R3 | Double clic / réseau instable (§25.3) | Clé d'idempotence + contrainte unique en base + tests de concurrence | 4 |
| R4 | Bruit des notifications (§25.4) | Sons par poste, configurables ; canaux filtrés par poste | 5 |
| R5 | Affluence (§25.5) | KDS en colonnes, filtres, regroupement ; diffusion d'événements ciblée ; tests de charge | 5, 11 |
| R6 | Commandes multi-postes (§25.6) | Statut par ligne ; tickets par poste ; statut global dérivé | 4, 5 |
| R7 | Addition partagée (§25.7) | Commande ≠ addition ; paiements partiels | 7 |
| R8 | Modification d'une transaction (§25.8) | Paiements immuables, annulation tracée | 7 |
| R9 | Promesse hors ligne (§25.9) | Niveau A honnête ; Edge seulement après prototype | 8, 10 |
| R10 | Fuite entre établissements (§25.10) | Scope obligatoire, clés étrangères composites, test d'isolation par endpoint | 1 → toutes |
| R11 | Adoption par le personnel (§25.11) | Gros boutons, 1 ou 2 gestes, guides métier (§23.4) | 5, 6, 11 |
| R12 | Matériel modeste (§25.12) | Bundle client minimal, images WebP en chargement différé, tests sur Android d'entrée de gamme | 4, 8, 11 |
| R13 | Fiscalité par pays (§25.13) | Règles fiscales sous forme de données ; décision D2 | 3, 7 |
| R14 | Dépendance aux fournisseurs (§25.14) | Interfaces `PaymentProvider`, `SmsChannel`, stockage abstrait, hébergeur absent du code | Toutes |
| R15 | Panne totale (§25.15) | Procédure papier documentée ; export imprimable du menu et des tables | 11 |
| R16 | **Poste de développement limité** (8 Go, CPU de 2012) | Option A de D1 ; tests lourds en CI | 0 |
| R17 | **HTTPS sur le réseau local (Edge)** : nom local, certificats, service worker | Prototype réseau dédié avant tout engagement (§12.3) | 10 |
| R18 | Notifications push peu fiables (iOS : uniquement pour une PWA installée) | La page de suivi reste le canal principal (§8.2) | V1.1 |
| R19 | Lecture audio bloquée par les navigateurs | Écran « Activer le son » au démarrage du KDS | 5 |
