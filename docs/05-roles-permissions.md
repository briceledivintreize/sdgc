# 05 — Rôles, permissions et règles d'accès

> Phase 1 (cahier §2.1, §11.2, §11.3, §13.4, §17) · Document exigé par le §23.4 (« rôles et permissions »).
> Ce document est complété à chaque phase : chaque nouvelle fonctionnalité ajoute ses permissions ici **et** dans `App\Modules\IdentityAccess\Permissions\Permission`.

## 1. Modèle d'accès

```
Organisation ──< Établissement
     │                │
organization_members  establishment_members
     │                │
     └── user_roles (rôle + portée : organisation OU établissement)
```

Un utilisateur **accède** à un établissement si et seulement si :
1. il est membre **actif** de l'organisation de l'établissement ; **et**
2. l'une des deux conditions suivantes est remplie :
   - il détient un rôle de **portée organisation** dans cette organisation (Propriétaire) ;
   - il est membre **actif** de l'établissement **et** y détient au moins un rôle.

Dans tous les autres cas, l'établissement **n'existe pas** pour lui : réponse 404, jamais 403, afin de ne pas révéler son existence.

Ses **permissions** dans un établissement sont l'**union** des permissions de ses rôles applicables : ses rôles d'organisation et ses rôles dans cet établissement. Un rôle détenu dans l'établissement A ne donne **aucun** droit dans l'établissement B (§11.2).

Un membre qui accède à l'établissement mais n'a pas la permission requise reçoit **403** (`forbidden`).

## 2. Permissions (Phase 1)

| Clé | Portée | Autorise |
|---|---|---|
| `establishments.create` | organisation | Créer un établissement dans l'organisation |
| `establishment.view` | établissement | Voir l'établissement et sa fiche |
| `establishment.update` | établissement | Modifier la fiche (nom, coordonnées, fuseau, devise, langue) |
| `team.view` | établissement | Voir les membres, leurs rôles et les invitations en attente |
| `team.invite` | établissement | Inviter une personne et révoquer une invitation |
| `team.manage` | établissement | Modifier les rôles d'un membre, le désactiver ou le réactiver |
| `roles.manage` | établissement | Créer, modifier et supprimer les rôles personnalisés de l'établissement |
| `audit.view` | établissement | Consulter le journal d'audit de l'établissement |

## 3. Rôles système

Les 10 rôles du §11.2 existent dès l'installation. Ils ne sont **ni modifiables ni supprimables**. Les phases suivantes leur ajouteront leurs permissions métier : commandes, KDS, caisse…

| Rôle | Clé | Portée | Permissions en Phase 1 |
|---|---|---|---|
| Propriétaire | `owner` | organisation | Toutes |
| Gérant | `manager` | établissement | Toutes les permissions d'établissement |
| Responsable de salle | `floor_manager` | établissement | `establishment.view`, `team.view` |
| Serveur | `waiter` | établissement | `establishment.view` |
| Cuisine | `kitchen` | établissement | `establishment.view` |
| Bar | `bar` | établissement | `establishment.view` |
| Caissier | `cashier` | établissement | `establishment.view` |
| Gestionnaire de stock | `stock_manager` | établissement | `establishment.view` |
| Auditeur / Lecture seule | `auditor` | établissement | `establishment.view`, `team.view`, `audit.view` |
| Administrateur plateforme | — | plateforme | **Hors Phase 1.** Les accès de support seront limités, justifiés et audités (§11.3) |

**Rôles personnalisés** : un utilisateur ayant `roles.manage` peut créer des rôles propres à l'établissement, toujours de portée établissement.

## 4. Règles métier

### Comptes du personnel
- **R1** — Identifiant de connexion : e-mail **ou** téléphone au format international (`+237…`). Au moins l'un des deux est obligatoire. Les deux sont uniques sur la plateforme.
- **R2** — L'e-mail est stocké en minuscules. Le téléphone est normalisé : `+` suivi de 8 à 15 chiffres.
- **R3** — Connexion limitée à 5 tentatives par minute et par couple identifiant + IP. Un compte désactivé ne peut pas se connecter.
- **R4** — Mot de passe : 10 caractères minimum, haché en bcrypt (ou Argon2id selon la configuration).

### Établissements
- **R5** — La création du premier établissement crée l'organisation, et son auteur en devient **Propriétaire**. Pour en ajouter d'autres, il faut `establishments.create` dans l'organisation.
- **R6** — Le slug d'un établissement est unique sur la plateforme. Il est généré à partir du nom et ne change pas lorsqu'on renomme l'établissement : il servira dans les URL publiques.
- **R7** — Un nouvel établissement a ses commandes **suspendues** (`order_acceptance_status = paused`). Elles ne pourront être ouvertes qu'une fois le menu publié (Phase 4).

### Attribution des rôles (anti-escalade)
- **R8** — On ne peut attribuer un rôle, par invitation ou modification, que si **toutes** ses permissions font partie de ses propres permissions dans l'établissement.
- **R9** — Les rôles de portée organisation (Propriétaire) ne s'attribuent pas par invitation d'établissement.
- **R10** — On ne peut ni modifier ses propres rôles, ni se désactiver soi-même. Le propriétaire de l'organisation ne peut pas être désactivé.
- **R11** — Un rôle personnalisé ne peut contenir que des permissions de portée établissement que son auteur possède. Un rôle personnalisé encore attribué ne peut pas être supprimé.

### Invitations
- **R12** — Une invitation vise un e-mail **ou** un téléphone, un établissement et un rôle. Elle expire après 7 jours (configurable).
- **R13** — Le jeton est aléatoire (32 octets). Seul son hash SHA-256 est stocké. Le lien n'est montré **qu'une fois**, à la création.
- **R14** — Envoi par e-mail si un e-mail est fourni. Pour un téléphone, le lien est **à transmettre manuellement** : il n'y a pas d'envoi SMS dans le MVP (§8.1).
- **R15** — Pour accepter, il faut que l'e-mail ou le téléphone du compte corresponde à la cible de l'invitation. Une personne sans compte en crée un depuis l'invitation, avec l'identifiant invité.
- **R16** — Une invitation est à **usage unique**. Elle devient inutilisable une fois acceptée, expirée ou révoquée.
- **R17** — On ne peut pas inviter quelqu'un qui est déjà membre actif de l'établissement. Une invitation en attente pour la même cible est remplacée par la nouvelle.

### Audit (§14.9, §17)
- **R18** — Sont journalisés, avec auteur, IP, user-agent et instantanés avant/après sans données sensibles :
  - création et modification d'établissement ;
  - création, révocation et acceptation d'invitation ;
  - changement de rôles, désactivation et réactivation de membre ;
  - création, modification et suppression de rôle.
- **R19** — Le journal est en ajout seul : aucune route ne permet de le modifier ou de le supprimer.

## 5. Mise en œuvre

- **Catalogue** : enum `Permission` et enum `SystemRole`. Ils sont synchronisés en base de façon idempotente par `php artisan sgdc:sync-permissions`, commande appelée par une migration.
- **Vérification** : contrat `IdentityAccess\Contracts\Authorizer`, qui expose `permissionsIn(userId, establishmentId)` et `authorize(…)`. Les permissions sont mémorisées pour la durée de la requête.
- **Contexte tenant** : le middleware `establishment.context` résout l'établissement de la route, vérifie l'accès (§1), renvoie 404 sinon, puis fixe `App\Support\Tenancy\TenantContext`.
- **Isolation** : les modèles portant `establishment_id` utilisent le trait `BelongsToEstablishment`. Une requête sans contexte lève `MissingTenantContext`.
- **Tests** : un test d'isolation A → B **par route d'établissement** (`tests/Feature/Tenancy/IsolationTest.php`, scénario 11). Un test supplémentaire échoue si une nouvelle route d'établissement n'est pas ajoutée à cette liste.
- **Contrat d'API** : `docs/api/openapi.json`, régénéré par `php artisan scramble:export --path=docs/api/openapi.json`. En local, une documentation navigable est disponible sur `/docs/api`.

## 6. Limites connues à la fin de la Phase 1

Elles sont documentées ici conformément au §27 (étape 8). Aucune n'est présentée comme disponible dans l'interface.

| Limite | Conséquence | Traitement prévu |
|---|---|---|
| Pas de « mot de passe oublié » | Un membre qui oublie son mot de passe ne peut pas le réinitialiser seul | À ajouter avant le pilote : par e-mail, puis par SMS lorsqu'un fournisseur sera choisi |
| Pas de vérification de l'e-mail à l'inscription directe | Un propriétaire peut s'inscrire avec un e-mail qu'il ne contrôle pas. Pour un compte créé depuis une invitation, l'e-mail est vérifié par le lien lui-même | À ajouter avant le pilote |
| Pas de transfert de propriété ni de suppression de compte | Le propriétaire initial reste propriétaire | Avec l'administration SaaS |
| Administrateur plateforme non implémenté | Aucun accès de support aux données des clients, ce qui est conforme au §11.3 tant que l'accès encadré n'existe pas | Phase dédiée à l'administration SaaS |
| Invitations par téléphone sans envoi | Le lien est copié et transmis manuellement (R14) | Quand un fournisseur SMS ou WhatsApp sera choisi (§8.1) |
| Permissions mémorisées par requête uniquement | Une requête SQL de plus par requête HTTP ; aucun risque de droits périmés | Cache inter-requêtes à évaluer en Phase 11 si nécessaire |
| Connexion par session web uniquement | Un client qui n'est pas l'application web reçoit `session_unavailable` | Jetons d'appareil pour les écrans KDS, à évaluer en Phase 5 |
