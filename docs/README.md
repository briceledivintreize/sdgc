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

## État au 29/11/2026

- Phase 0 : documents de cadrage **terminés**.
- Socle technique **en place** selon D1 = option A (native) : tests, analyse statique, build et E2E au vert en local.
- Restent ouverts :
  - D3 décidée (GitHub, `briceledivintreize/sdgc`) : la CI tournera au premier push ;
  - construction de l'image Docker : à faire en CI ou après installation de WSL2.
- Dépôt Git initialisé, aucun commit.
