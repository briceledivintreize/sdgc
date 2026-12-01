# 03 — Plan d'implémentation par phases

> Phase 0 — livrable 4/5 (cahier §0.2, §22, §27) · 29/11/2026
> L'ordre des phases est celui du §22. On ne lance **jamais plusieurs phases en parallèle** : une phase n'est terminée que lorsque ses critères de sortie sont remplis.

## Méthode appliquée à chaque module (§27)

1. Relire la section du cahier concernée.
2. Vérifier les dépendances avec les modules déjà livrés.
3. Écrire les règles métier, les permissions et les états.
4. Concevoir les migrations et les contrats d'API (OpenAPI).
5. Implémenter le parcours complet, de l'API à l'interface.
6. Écrire les tests : unitaires, intégration, isolation tenant, idempotence.
7. Vérifier l'interface sur mobile et sur tablette.
8. Documenter les limites restantes.

**Compte rendu de fin d'étape** (§0.1 règle 10) : ce qui est terminé, ce qui reste, les fichiers importants modifiés et les tests exécutés avec leur résultat.

## Périmètre

| Bloc | Phases | Correspondance §3.2 |
|---|---|---|
| **MVP** | 0 → 8 | Liste « MVP indispensable » complète |
| Pilote | Jalon après la Phase 8 | §22 : « valider le MVP dans un établissement pilote avant de généraliser » |
| V1.1 | 9, puis réservations, impression et push (E9) | Chat, stocks, rapports avancés |
| V2 | 10 | Edge complet, synchronisation |
| Lancement | 11 | Préproduction |

---

## Phase 0 — Audit et fondations

**Contenu**
- [x] Audit, architecture, blocages, plan, variables : ce dossier `docs/`.
- [x] Blocages B2 à B4 levés selon D1 = option A (Composer 2.11, PostgreSQL 18.7, `pdo_pgsql`) ; `git init`. *Projet laissé dans `Downloads` (B5) : à déplacer quand vous le souhaitez.*
- [x] Squelette Laravel 13 (PHP 8.4) + Vite 8 + Vue 3.5 + TypeScript + Tailwind 4, avec les deux points d'entrée `client` et `pro`.
- [x] Convention `app/Modules/*` documentée et vérifiée (les modules sont créés à leur phase) ; `Support/Money`.
- [x] Outils qualité : Pint, Larastan niveau 8, ESLint, Prettier ; Pest 5 + tests d'architecture ; Vitest ; Playwright (Chromium seul).
- [x] Format d'erreur RFC 9457, versionnage `/api/v1`, limitation de débit. *Le squelette OpenAPI est reporté à la Phase 1, avec les premiers vrais endpoints.*
- [x] `Dockerfile` multi-étapes + `compose.yaml`. *Image construite avec succès en CI (moteur Docker indisponible en local, B1).*
- [x] CI GitHub Actions (`github.com/briceledivintreize/sdgc`, D3) : lint, analyse statique, tests sur PostgreSQL 18, E2E, build de l'image. **Au vert.**
- [x] `.env.example` complet ; `README` d'installation ; route de santé `/up` ; `/api/v1/system/status`.

**Livrable** : application exécutable, architecture documentée.
**Critères de sortie** : installation à partir du README sur un poste vierge ; CI au vert ; `/up` répond ; un test d'architecture échoue volontairement si un module importe le modèle d'un autre.

## Phase 1 — Identité et multi-tenancy

**Contenu** — *réalisé le 29/11/2026, règles détaillées dans [05-roles-permissions.md](05-roles-permissions.md)*
- [x] Authentification du personnel (e-mail ou téléphone), limitation des tentatives.
- [x] Organisations, établissements, membres.
- [x] Rôles système et personnalisés, permissions, deux portées, garde-fous anti-escalade.
- [x] Invitations (e-mail, ou lien à transmettre pour un téléphone).
- [x] Trait `BelongsToEstablishment`, middleware de contexte, contrat `Authorizer`. Les vérifications passent par l'`Authorizer` plutôt que par des Policies Laravel : il couvre les deux portées.
- [x] Journal d'audit en ajout seul.
- [ ] ~~`plans` + `establishment_features` (D6)~~ — **reporté** : aucune fonctionnalité ne les utilise encore (voir D6 révisée).
- [x] Interface `pro` : connexion, inscription, établissements, fiche, équipe, rôles, journal, acceptation d'invitation.
- [x] Spécification OpenAPI générée (`docs/api/openapi.json`, Scramble).

**Livrable** : un propriétaire crée un établissement et invite son équipe. **Atteint**, vérifié par le test E2E `tests/e2e/phase1-team.spec.ts` en mobile et en tablette.
**Tests** : permissions par rôle ; cumul de rôles ; **isolation A/B sur chaque endpoint** (scénario 11, avec un test qui échoue si une route d'établissement n'est pas couverte) ; invitation expirée, révoquée ou réutilisée.

## Phase 2 — Espaces, tables et QR Codes

**Contenu** — *réalisé le 29/11/2026, règles R20 à R43 dans [06-salle-tables-qr.md](06-salle-tables-qr.md)*
- [x] Zones, tables (types et statuts), sessions de table (ouverture, clôture, exclusivité sous verrou, partage paramétrable, serveur responsable).
- [x] Jetons QR : génération, hachage + chiffrement, rotation, révocation, test/production. Un seul jeton actif par type, garanti par un index unique partiel.
- [x] Téléchargement SVG/PNG, planche PDF avec le nom de l'établissement et le numéro de table, marquage « imprimé ».
- [x] Résolution publique `/q/{token}` sans effet de bord, session client dans un cookie httpOnly.
- [x] Paramètres d'établissement typés (§19) : partage de table, statut après clôture.

**Livrable** : un QR Code ouvre le bon établissement et la bonne table. **Atteint**, vérifié par `tests/e2e/phase2-floor-qr.spec.ts` en mobile et en tablette. Le QR imprimé est relu par un décodeur dans les tests PHP.
**Tests** : scénarios 1 (partie table), 2 (sessions indépendantes), 16 (nouvelle session après clôture), 17 (QR révoqué) ; jeton invalide ou forgé ; table hors service.

## Phase 3 — Catalogue

**Contenu** — *réalisé le 30/11/2026, règles R44 à R65 dans [07-catalogue.md](07-catalogue.md)*
- [x] Catégories et sous-catégories (deux niveaux).
- [x] Produits : textes traduisibles, allergènes, tags, quantité maximale, référence, temps de préparation.
- [x] Images réencodées en WebP par tâche de file, métadonnées (GPS) supprimées, servies par `/media`.
- [x] Groupes d'options (obligatoire, unique ou multiple, min/max) et options avec supplément, enregistrés en un seul envoi.
- [x] Disponibilité : brouillon / en vente / épuisé, catégorie masquée, plages horaires (y compris après minuit), zones.
- [x] Postes de préparation et routage, avec poste par défaut. Publication refusée sans poste.
- [x] Règles fiscales (D2 : TTC par défaut) et calcul en entiers testé ; version du catalogue ; devise figée dès le premier produit.
- [x] Action rapide « épuisé » pour la cuisine, le bar et la salle.

**Livrable** : un gérant publie et gère le menu. **Atteint**, vérifié par `tests/e2e/phase3-menu.spec.ts` en mobile et en tablette, photo comprise.
**Tests** : validation des options ; disponibilité horaire ; produit sans poste ; changement de prix → incrément de version + audit.

## Phase 4 — Commandes

**Contenu** — *réalisé le 30/11/2026, règles R66 à R85 dans [08-commandes.md](08-commandes.md)*
- [x] Menu public mis en cache par version du catalogue ; disponibilité recalculée à chaque requête.
- [x] Interface client : menu, recherche, détail, options, panier persistant, devis du serveur, confirmation avec clé d'idempotence, page de suivi, « mes commandes ».
- [x] `SubmitOrder` : recalcul serveur, copies figées, numérotation par journée d'exploitation, session de table ouverte automatiquement, historique.
- [x] Machines à états des commandes et des lignes : transitions définies et testées, utilisées à partir de la Phase 5.
- [x] `sync_events` utilisé comme journal d'événements (`OrderSubmitted`, dans la même transaction).
- [x] Ouverture et suspension des commandes ; liste des commandes du jour pour le personnel (lecture seule).

**Livrable** : un client passe une commande complète depuis son téléphone. **Atteint**, vérifié par `tests/e2e/phase4-orders.spec.ts` en mobile et en tablette.
**Tests** : scénarios 1, 6 (produit devenu indisponible), 7 (double clic et réponse perdue → une seule commande) ; prix modifié par le client → ignoré ; totaux, taxes, arrondis ; numérotation et bascule de journée.

## Phase 5 — Opérations temps réel

**Contenu** — *réalisé le 30/11/2026, règles R86 à R108 dans [09-operations-temps-reel.md](09-operations-temps-reel.md)*
- [x] Reverb et canaux privés autorisés (commandes, poste, suivi client par jeton).
- [x] Tableau des commandes : acceptation, refus avec motif, mise en attente, annulation avec motif, priorité manuelle tracée.
- [x] KDS cuisine et bar : colonnes, chronomètre, traitement par ligne et par ticket, plein écran, filtres, sons, indicateur de connexion ; attribution du personnel aux postes.
- [x] Tâche planifiée des retards (`orders:flag-late`, chaque minute).

**Livrable** : le personnel reçoit et traite les commandes sans recharger la page. **Atteint**, vérifié par `tests/e2e/phase5-operations.spec.ts` avec un vrai serveur Reverb.
**Tests** : scénarios 3 (routage), 4 (partiellement prête), 13 (annulation avec motif et auteur), 18 (retard signalé) ; un employé non autorisé ne peut pas s'abonner au canal ; resynchronisation après coupure.

## Phase 6 — Salle et livraison

**Contenu** — *réalisé le 30/11/2026, règles R109 à R127 dans [10-salle-livraison.md](10-salle-livraison.md)*
- [x] Liste des commandes prêtes, avec la table mise en évidence (écran Service).
- [x] Affectation, prise en charge, confirmation de livraison par ligne.
- [x] Signalement d'un article manquant ou d'une erreur, et sa résolution.
- [x] Plan des tables avec statuts, en direct.
- [x] `service_requests` : appel serveur et addition (D5).
- [x] Notifications in-app (cloche, canal personnel).

**Livrable** : le serveur livre la bonne commande à la bonne table. **Atteint**, vérifié par `tests/e2e/phase6-service.spec.ts` avec un vrai serveur Reverb.
**Tests** : scénarios 5 (boissons puis plats), 12 (demande d'addition) ; « livrée » uniquement après confirmation ; table non libérée automatiquement.

## Phase 7 — Finance

**Contenu** — *réalisé le 30/11/2026, règles R128 à R145 dans [11-finance.md](11-finance.md)*
- [x] Additions dans les trois modes (par commande, regroupée par table, partagée).
- [x] Paiements manuels (espèces, carte au terminal, Mobile Money hors ligne, autre) avec idempotence.
- [x] Paiements partiels, pourboire, annulation et remboursement avec motif.
- [x] Caisse : ouverture, mouvements, clôture, écart.
- [x] Définition écrite des indicateurs (E10, R144) ; rapports distinguant commandes créées, livrées, clôturées et encaissées (§9.5).
- [x] Tableau de bord gérant avec des **données réelles** (§11.1, R145).

**Livrable** : le gérant suit les montants dus et encaissés. **Atteint**, vérifié par `tests/e2e/phase7-finance.spec.ts`.
**Tests** : scénarios 14 (double paiement), 15 (clôture de caisse) ; trop-perçu refusé ; paiement jamais supprimé ; exactitude des rapports.

## Phase 8 — PWA et robustesse réseau

**Contenu** — *réalisé le 30/11/2026, règles R146 à R156 dans [12-pwa-reseau.md](12-pwa-reseau.md)*
- [x] Installation PWA (`client` et `pro`), pré-cache de la coquille, menu en cache, panier local.
- [x] Bandeau de connexion ; renvoi manuel avec la même clé d'idempotence ; reprise après reconnexion.
- [x] Tests de déconnexion Playwright (mode hors ligne simulé).
- [x] Documentation des limites hors ligne (§23.4) : [12-pwa-reseau.md](12-pwa-reseau.md) §3.

**Livrable** : mode dégradé clairement géré. **Atteint**, vérifié par `tests/e2e/phase8-offline.spec.ts`.
**Tests** : scénario 8 (perte d'Internet → aucune fausse confirmation) ; scénario E2E principal complet (§21.3) en mobile et tablette.

### Jalon MVP → pilote

Vérifier les 11 critères du §21.4 : **fait**, voir [12-pwa-reseau.md](12-pwa-reseau.md) §6. Ensuite, réaliser un socle minimal de préproduction (sauvegardes testées, supervision, HTTPS, audit de sécurité de base) **avant** le pilote dans un établissement réel. Les corrections issues du terrain sont prioritaires sur la Phase 9.

**Socle de préproduction** — *réalisé le 30/11/2026, règles R172 à R184 dans [14-preproduction.md](14-preproduction.md)*
- [x] Sauvegardes quotidiennes chiffrées (base et fichiers), rétention, stockage compatible S3 hors du serveur.
- [x] Restauration de contrôle hebdomadaire, complète, comparée au manifeste table par table.
- [x] Supervision : état détaillé sur jeton, alertes critiques, requêtes lentes, battement de l'ordonnanceur.
- [x] HTTPS (Caddy), en-têtes de sécurité et CSP, contrôle de configuration bloquant au démarrage.
- [x] Audit de base : dépendances en CI, revue du §17 avec ses écarts.

**Décisions D2 et D7 appliquées** (01/12/2026) : pays d'Afrique de l'Ouest, devises et pays de l'établissement ; conservation et anonymisation des données ([15-donnees-personnelles.md](15-donnees-personnelles.md)).

**Reste avant le pilote** : VPS et domaine (D3), stockage S3 réel, premier déploiement de staging et restauration sur ce serveur ; taux de TVA du Togo confirmé par le comptable ; durées de conservation confirmées au regard du droit togolais.

## Phase 9 — Chat, stocks et analytics (V1.1)

**Contenu** — *réalisé le 30/11/2026, règles R157 à R171 dans [13-chat-stocks-analytics.md](13-chat-stocks-analytics.md)*
- [x] Conversations liées aux commandes : lu/non lu, anti-spam (débit, volume, 24 h), clôture et réouverture, aucune action sur la commande (R162).
- [x] Stocks : articles en quantités exactes, entrées, sorties, pertes motivées, inventaires, alerte de seuil unique et réarmée, alertes au tableau de bord.
- [x] Rapports avancés (§26) : délais, taux d'annulation et de réclamation, retards, commandes par session, ventes par jour et par heure.
- [x] Exports protégés (§17) : ventes, paiements, caisse ; permission dédiée, débit limité, journalisés, sans donnée client.

**Livrable** : expérience de gestion enrichie. **Atteint**, vérifié par `tests/e2e/phase9-management.spec.ts`.
**Tests** : isolation du chat par jeton et par établissement ; alerte de stock unique ; exactitude des indicateurs ; exports sans donnée personnelle ni injection de formule.

Puis, à planifier : réservations, impression des tickets, notifications push (E9), déduction de stock par recette (V2).

## Phase 10 — Edge et synchronisation complète (V2)

1. **Prototype réseau d'abord** (§12.3) : DNS local, certificat valide pour un nom local, comportement des téléphones sur le Wi-Fi du lieu, portail captif.
   - [x] Kit d'essai (01/12/2026, règles R191 à R196 dans [16-edge-prototype-reseau.md](16-edge-prototype-reseau.md)) : pile `compose.edge.yaml` (même image, `APP_NODE_ROLE=edge`), trois stratégies d'accès HTTPS validées par Caddy en CI, page `/diagnostic-reseau`, protocole et critères go/no-go.
   - [ ] Essai sur place avec le matériel (mini-PC, routeur à DNS local, téléphones), résultats et décision consignés dans docs/16 §5.
2. Ensuite seulement :
   - image en `APP_NODE_ROLE=edge` et enregistrement du nœud ;
   - synchronisation bidirectionnelle des `sync_events` avec accusés de réception ;
   - journal des conflits et revue manuelle des conflits financiers ;
   - sauvegardes locales et procédure de récupération.

**Tests** : scénarios 9 (Edge opérationnel pendant la coupure) et 10 (retour d'Internet sans duplication).

## Phase 11 — Préproduction et lancement

Tests de charge, audit de sécurité, sauvegardes et restauration testées, supervision et alertes, documentation complète (§23.4 : 14 documents), formation, pilote élargi.

**Avancement (01/12/2026), sans le serveur réel** :
- [x] Scénario de charge `tests/load/rush.mjs` et première mesure locale indicative ; 3 défauts de limitation corrigés ([18-tests-de-charge.md](18-tests-de-charge.md)).
- [x] Revue de sécurité interne, avec 6 corrections ([17-revue-securite.md](17-revue-securite.md)).
- [x] Documentation du §23.4 :
  - installation (`README.md`), variables (04), architecture (01), modèle de données (19) ;
  - API (OpenAPI), rôles et permissions (05) ;
  - sauvegarde, restauration et déploiement (14) ; mode hors ligne et limites (12, 16) ;
  - guides du gérant, du serveur, de la cuisine et du bar, et de l'administrateur (`docs/guides/`).
- [ ] Mesure de charge et audit externe sur le serveur de staging (D3).
- [ ] Formation du personnel du pilote, à partir des guides.

---

## Traçabilité des scénarios métier (§20)

| Scénario | Phase | Scénario | Phase |
|---|---|---|---|
| 1 Table 08 enregistrée | 2, 4 | 10 Synchronisation sans doublon | 10 |
| 2 Deux clients, même QR | 2, 4 | 11 Accès à un autre établissement refusé | 1 |
| 3 Plat + cocktail routés | 5 | 12 Demande d'addition | 6 |
| 4 Bar prêt avant la cuisine | 5 | 13 Annulation après acceptation | 5 |
| 5 Boissons puis plats | 6 | 14 Paiement envoyé deux fois | 7 |
| 6 Produit devenu indisponible | 4 | 15 Clôture de caisse | 7 |
| 7 Double clic sur « Commander » | 4 | 16 Table fermée → nouvelle session | 2 |
| 8 Perte d'Internet | 8 | 17 QR révoqué | 2 |
| 9 Edge opérationnel | 10 | 18 Commande sans réponse signalée | 5 |

Chaque scénario devient au moins un test automatisé portant son numéro (ex. `it('scénario 7 : double clic → une seule commande')`).

## Critères de livraison MVP (§21.4) → phase de preuve

| Critère | Prouvé en |
|---|---|
| Parcours QR → commande → préparation → livraison de bout en bout | 6 (E2E complet en 8) |
| Table détectée automatiquement | 2, 4 |
| Aucune commande dupliquée | 4 |
| Les postes reçoivent les bons articles | 5 |
| Permissions appliquées côté serveur | 1, puis chaque phase |
| Totaux recalculés côté serveur | 4 |
| Commandes historisées | 4 |
| Tableaux de bord sur données réelles | 7 |
| Erreurs réseau gérées honnêtement | 8 |
| Tests critiques au vert | Chaque phase (CI) |
| Installation et configuration documentées | 0, mis à jour à chaque phase |
