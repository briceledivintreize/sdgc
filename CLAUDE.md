# Consignes pour les agents de code

## Source de vérité

Le fichier `cahier_conception_plateforme_commande_qr_gestion_etablissements.md` est la référence de tout le projet : consignes, périmètre, modèle de données, phases et critères d'acceptation.

- Relire la section concernée **avant** de travailler sur un module (§27).
- Les décisions et précisions d'implémentation sont dans `docs/`. En particulier :
  - `docs/01-architecture.md` ;
  - `docs/02-blocages-et-risques.md` (décisions D1 à D6) ;
  - `docs/03-plan-implementation.md` (phases et critères de sortie).

## Règles impératives (cahier §0.1, résumé)

- Aucun `git push --force`, aucune réinitialisation destructive, aucun déploiement sans autorisation.
- Aucune suppression de données, de migrations ou de fonctionnalités sans autorisation explicite.
- Aucun secret dans le dépôt : utiliser `.env` (ignoré par Git) et documenter dans `.env.example`.
- Ne jamais simuler une fonctionnalité comme si elle était opérationnelle.
- Le serveur fait autorité sur les prix, les totaux, les états et les permissions.
- Chaque fonctionnalité est reliée à ses permissions, règles, états, validations et tests.
- Isolation multi-tenant stricte, avec un test d'isolation par endpoint.
- Ne pas commencer le mode Edge avant le parcours Cloud complet et le mode dégradé PWA.
- Travailler par étapes. À chaque étape, indiquer ce qui est fait, ce qui reste, les fichiers modifiés et les tests exécutés.

## Conventions

- Code et identifiants en anglais ; interface et documentation en français.
- PHP : `declare(strict_types=1)`, Pint, Larastan niveau 8.
- Montants en entiers (unité mineure) via `App\Support\Money\Money`. Jamais de flottants.
- Erreurs d'API au format RFC 9457, via `App\Support\Http\ProblemDetails` et `App\Support\Errors\BusinessRuleViolation`.
- Frontières entre modules : voir `app/Modules/README.md`. Elles sont vérifiées par `tests/Architecture`.
- Jamais de service propre à la requête (`TenantContext`, `Authorizer`, `EstablishmentDirectory`, `Request`) injecté dans le **constructeur** d'un contrôleur : Laravel met les contrôleurs en cache sur leur route. Utiliser `$this->tenant()`, `$this->authorizer()` ou l'injection de méthode.
- Toute nouvelle route d'établissement doit être ajoutée à `tests/Feature/Tenancy/IsolationTest.php`. Un test échoue sinon.
- Tests sur PostgreSQL (base `sgdc_testing`), jamais sur SQLite.

## Commandes de vérification

```
vendor/bin/pest
composer lint
composer analyse
npm run lint
npm run format:check
npm run typecheck
npm test
npm run build
npm run test:e2e
```
