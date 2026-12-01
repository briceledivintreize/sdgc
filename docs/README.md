# Documentation — Plateforme de commande QR et de gestion des établissements

Document de référence : [`../cahier_conception_plateforme_commande_qr_gestion_etablissements.md`](../cahier_conception_plateforme_commande_qr_gestion_etablissements.md). En cas de doute, **le cahier fait foi**.

## Phase 0 — livrables exigés par le §0.2 du cahier

| # | Document | Contenu |
|---|---|---|
| 1 | [00-audit-environnement.md](00-audit-environnement.md) | État du dépôt, du poste et des outils ; versions stables retenues |
| 2 | [01-architecture.md](01-architecture.md) | Monolithe modulaire, multi-tenancy, QR, cœur commande, finance, temps réel, PWA, modèle de données |
| 3 | [02-blocages-et-risques.md](02-blocages-et-risques.md) | Blocages techniques, décisions D1 à D6, écarts du cahier, registre des risques |
| 4 | [03-plan-implementation.md](03-plan-implementation.md) | Phases 0 à 11, critères de sortie, traçabilité des scénarios §20 et des critères §21.4 |
| 5 | [04-variables-et-services.md](04-variables-et-services.md) | Variables d'environnement et services externes |

## Documentation par phase

| Document | Contenu |
|---|---|
| [05-roles-permissions.md](05-roles-permissions.md) | Phase 1 : modèle d'accès, permissions, rôles système, règles R1 à R19, limites connues |
| [06-salle-tables-qr.md](06-salle-tables-qr.md) | Phase 2 : zones, tables, sessions, QR Codes, sessions client, règles R20 à R43, limites connues |
| [07-catalogue.md](07-catalogue.md) | Phase 3 : menu, options, disponibilités, postes, taxes, images, règles R44 à R65, limites connues |
| [08-commandes.md](08-commandes.md) | Phase 4 : menu public, panier, devis, soumission, idempotence, numérotation, suivi, règles R66 à R85, limites connues |
| [09-operations-temps-reel.md](09-operations-temps-reel.md) | Phase 5 : tableau des commandes, décisions, postes (KDS), temps réel, retards, règles R86 à R108, limites connues |
| [10-salle-livraison.md](10-salle-livraison.md) | Phase 6 : écran Service, affectation et livraison par ligne, signalements, demandes des clients, plan de salle, notifications, règles R109 à R127, limites connues |
| [11-finance.md](11-finance.md) | Phase 7 : additions, paiements, remboursements, caisse, définitions des indicateurs, rapports, tableau de bord, règles R128 à R145, limites connues |
| [12-pwa-reseau.md](12-pwa-reseau.md) | Phase 8 : PWA installables, cache, mode dégradé, aucune fausse confirmation, limites hors ligne, critères MVP du §21.4, règles R146 à R156 |
| [13-chat-stocks-analytics.md](13-chat-stocks-analytics.md) | Phase 9 : chat lié aux commandes, stocks et alertes de seuil, rapports de performance, exports CSV protégés, règles R157 à R171, limites connues |
| [14-preproduction.md](14-preproduction.md) | Socle de préproduction : sauvegardes chiffrées et restauration testée, supervision et alertes, en-têtes de sécurité, contrôle de configuration, procédures de restauration et de déploiement, revue du §17, règles R172 à R184 |
| [15-donnees-personnelles.md](15-donnees-personnelles.md) | Décision D7 : inventaire des données personnelles des clients, anonymisation après 90 jours, purge des sessions, journal et simulation, règles R185 à R190 |
| [16-edge-prototype-reseau.md](16-edge-prototype-reseau.md) | Phase 10, étape 1 : prototype réseau du mode Edge, trois stratégies d'accès (DNS local, autorité interne, HTTP), protocole d'essai et critères go/no-go, kit (`compose.edge.yaml`, page de diagnostic), règles R191 à R196 |
| [17-revue-securite.md](17-revue-securite.md) | Revue de sécurité interne : contrôle systématique des autorisations (114 routes), constats et corrections, risques résiduels pour l'audit externe |
| [18-tests-de-charge.md](18-tests-de-charge.md) | Scénario « coup de feu » (`tests/load/rush.mjs`), défauts de limitation corrigés, première mesure locale indicative, protocole de mesure sur le serveur réel |
| [19-modele-de-donnees.md](19-modele-de-donnees.md) | Modèle de données : principes, domaines, cycle d'une commande ; annexe générée depuis la base (tables, colonnes, clés étrangères) |
| [guides/](guides/) | Guides du gérant, du serveur, de la cuisine et du bar, de l'administrateur de la plateforme (§23.4) |
| [api/openapi.json](api/openapi.json) | Contrat de l'API v1 (OpenAPI, généré par Scramble) |

## État au 30/11/2026

- **Phase 0 terminée** : cadrage, socle technique, CI au vert (backend, frontend, E2E, image Docker).
- **Phase 1 terminée** (identité et multi-tenancy) : CI au vert sur le commit `7caa5ab`.
- **Phase 2 terminée** (salle, tables, QR Codes) : CI au vert sur le commit `59b9699`.
- **Phase 3 terminée** (catalogue) : 356 tests Pest, 14 tests Vitest, 22 tests E2E ; Larastan niveau 8 sans erreur. CI au vert sur le commit `5cc07b1`.
- **Phase 4 terminée** (commandes) : 425 tests Pest, 22 tests Vitest, 26 tests E2E ; Larastan niveau 8 sans erreur. CI au vert sur le commit `af49233`.
- **Phase 5 terminée** (opérations temps réel) : 501 tests Pest, 31 tests Vitest, 28 tests E2E ; Larastan niveau 8 sans erreur. CI au vert sur le commit `bf04828`.
- **Phase 6 terminée** (salle et livraison) : 550 tests Pest, 31 tests Vitest, 29 tests E2E ; Larastan niveau 8 sans erreur. CI au vert sur le commit `8470a03`.
- **Phase 7 terminée** (finance) : 608 tests Pest, 34 tests Vitest, 30 tests E2E ; Larastan niveau 8 sans erreur. CI au vert sur le commit `8f128a8`.
- **Phase 8 terminée** (PWA et robustesse réseau) : 612 tests Pest, 36 tests Vitest, 34 tests E2E ; Larastan niveau 8 sans erreur. Les 11 critères du §21.4 sont vérifiés (docs/12 §6). CI au vert sur le commit `688e956`.
- **Phase 9 terminée** (chat, stocks et analytics, V1.1) : 654 tests Pest, 38 tests Vitest, 36 tests E2E ; Larastan niveau 8 sans erreur. Règles R157 à R171 (docs/13). CI au vert sur le commit `04584f2`.
- **Socle de préproduction réalisé** : sauvegardes chiffrées avec restauration de contrôle, supervision, CSP et en-têtes, contrôle de démarrage, audit des dépendances (docs/14). 696 tests Pest, 38 tests Vitest, 37 tests E2E ; Larastan niveau 8 sans erreur. CI au vert sur le commit `c6738f5`, image Docker comprise.
- **Décisions D2 et D7 appliquées** (01/12/2026) : pilote au Togo (XOF), 16 pays d'Afrique de l'Ouest pris en charge, prix TTC sans frais de service ; anonymisation des données des clients après 90 jours (docs/15). 710 tests Pest, 41 tests Vitest, 38 tests E2E ; Larastan niveau 8 sans erreur. CI au vert sur le commit `bc6b1de`.
- **Phase 10 commencée** (01/12/2026) : kit du prototype réseau Edge prêt (docs/16) ; l'essai sur place attend le matériel. Aucun code de synchronisation avant ses résultats (R191). 717 tests Pest, 46 tests Vitest, 40 tests E2E ; Larastan niveau 8 sans erreur. Correction : perte de session aléatoire juste après connexion ou inscription (docs/12 §4).
- **Phase 11 avancée** (01/12/2026), sans attendre le serveur :
  - effacement sur demande des données d'un client (docs/15 R197 à R199) ;
  - revue de sécurité interne, avec 6 corrections (docs/17) ;
  - scénario de charge et 3 défauts de limitation corrigés (docs/18) ;
  - modèle de données (docs/19) et guides utilisateurs (docs/guides).
  - 842 tests Pest, 46 tests Vitest, 41 tests E2E ; Larastan niveau 8 sans erreur.
- **Avant le pilote** : VPS et domaine (D3), stockage S3 réel, déploiement de staging avec restauration sur ce serveur ; taux de TVA confirmé par le comptable ; durées de conservation confirmées au regard du droit togolais.
- Facultatif : sortir le projet du dossier `Downloads` (B5).
