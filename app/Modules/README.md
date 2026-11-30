# Modules métier

Monolithe modulaire (cahier §13.1, §13.3). Conception détaillée : [`docs/01-architecture.md`](../../docs/01-architecture.md), §3.

Un module est créé **au moment où sa phase commence**, et pas avant : on ne crée pas de dossiers vides par anticipation.

| Module | Phase |
|---|---|
| IdentityAccess, Tenancy, Establishments, AuditSecurity | 1 (**créés**) |
| Subscriptions | Avec la première fonction soumise à abonnement (D6 révisée) |
| FloorManagement, QrAccess | 2 (**créés**) |
| Catalog, PricingTaxes | 3 (**créés**) |
| Ordering | 4 (**créé**) |
| KitchenBar | 5 (**créé**) |
| Messaging (notifications) | 6 (**créé**). La livraison est portée par `Ordering` (docs/01 §7.2, précision Phase 6) |
| Billing, CashRegister, Analytics | 7 (**créés**) |
| Messaging (chat), Inventory | 9 (**créés** : chat dans `Messaging`, module `Inventory`) |
| Operations (sauvegardes, supervision, contrôle de configuration) | Préproduction (**créé**, docs/14) |
| EdgeSync | 10 |

## Structure d'un module

```
app/Modules/<Module>/
  Contracts/   interface publique pour les autres modules  ← seul point d'accès externe
  Events/      événements métier (publics)
  Data/        DTO échangés via les contrats (publics)
  Models/      Eloquent (privé)
  Actions/     cas d'usage, une intention métier par classe (privé)
  States/      enums d'état et transitions autorisées (privé)
  Policies/    autorisations (privé)
  Http/        Controllers, Requests, Resources (privé)
  Providers/<Module>ServiceProvider.php   à déclarer dans bootstrap/providers.php
```

## Règles

- Un module ne dépend que des `Contracts`, `Events` et `Data` d'un autre module.
- Ces règles sont vérifiées automatiquement par `tests/Architecture/ModuleBoundariesTest.php`.
- Les migrations vivent dans `database/migrations`, préfixées par le module (par exemple `…_ordering_create_orders_table.php`).
- Chaque fichier commence par `declare(strict_types=1);`.
