# 06 — Salle, tables, sessions et QR Codes

> Phase 2 (cahier §4.1, §4.3, §5, §14.2, §14.5, §15.2 ; scénarios 1, 2, 16, 17)
> Les règles sont numérotées à la suite de [05-roles-permissions.md](05-roles-permissions.md).

## 1. Modèle

```
Établissement ──< Zone (areas) ──< Table (service_tables) ──< Jeton QR (table_qr_tokens)
                                        │
                                        ├──< Session de table (table_sessions) : période d'occupation
                                        └──< Session client (customer_sessions) : un navigateur, après un scan
```

Le cahier distingue cinq notions (§4.3) : table, session de table, visiteur, commande et addition. Les trois premières existent dès cette phase. La commande arrive en Phase 4, l'addition en Phase 7.

## 2. Permissions ajoutées

| Clé | Autorise | Rôles système |
|---|---|---|
| `floor.view` | Voir les zones, tables, statuts et sessions | Gérant, Responsable de salle, Serveur, Caissier, Auditeur |
| `floor.manage` | Créer et modifier zones et tables, mettre hors service, régler les paramètres de salle | Gérant, Responsable de salle |
| `tables.operate` | Ouvrir et clôturer une session de table, changer le statut opérationnel (à nettoyer, disponible, réservée) | Gérant, Responsable de salle, Serveur, Caissier |
| `qr.manage` | Générer, régénérer, révoquer, télécharger et imprimer les QR Codes | Gérant, Responsable de salle |

Le Propriétaire détient toutes les permissions.

## 3. Règles

### Zones et tables
- **R20** — Le nom d'une zone est unique dans l'établissement, de même que le nom visible d'une table (« 08 », « VIP 2 »…).
- **R21** — Type de table : table, comptoir, banquette, place, cabine ou salon privé. La capacité est un entier de 1 à 100.
- **R22** — Une zone ne peut être supprimée que si elle ne contient aucune table. Une table ne peut être supprimée que si elle n'a jamais eu de session. Sinon, on la met **hors service** pour préserver l'historique (§0.1 r.4).

### Statuts de table (§5.2)
- **R23** — Statuts : `available` (disponible), `occupied` (occupée), `reserved` (réservée), `cleaning` (à nettoyer), `out_of_service` (hors service).
- **R24** — Seuls l'ouverture et la clôture de session font passer une table à « occupée » ou la libèrent. Ces statuts ne se choisissent pas à la main.
- **R25** — Tant qu'une session est ouverte, la table ne peut pas être déclarée disponible, à nettoyer ou hors service.
- **R26** — La mise hors service exige `floor.manage`. Les autres changements exigent `tables.operate`.

### Sessions de table (§5.3)
- **R27** — Une session s'ouvre sur une table qui n'est pas hors service. On peut y préciser le nombre de convives et un serveur responsable, membre actif de l'établissement. Ces deux champs sont facultatifs.
- **R28** — Une seule session ouverte par table, **sauf** si le paramètre `tables.allow_shared_sessions` est activé. La règle est garantie sous verrou de ligne.
- **R29** — La clôture est une **action explicite** (refusée depuis la Phase 6 tant qu'une commande de la session est en cours, docs/10 R127). La table passe ensuite au statut défini par `tables.status_after_close` : `available` par défaut, ou `cleaning`.
- **R30** — À la clôture, toutes les sessions client actives de la table sont **expirées**. Le téléphone du groupe précédent ne peut donc pas commander pour le groupe suivant (scénario 16).
- **R31** — **[Précision]** Scanner un QR Code n'ouvre **pas** de session de table. Sinon, un passant ou l'aperçu automatique d'un lien occuperait la table. La session est ouverte par le personnel, ou automatiquement à la première commande (Phase 4, selon le §5.2 : « dès la première commande acceptée, selon les paramètres »).

### Jetons QR (§4.1, §5.4)
- **R32** — Le jeton fait 32 octets aléatoires. Il ne contient aucun identifiant interne. Il est stocké sous forme de **hash SHA-256** pour la recherche, **et chiffré** avec la clé de l'application pour pouvoir **retélécharger** le QR plus tard. Une fuite de la seule base ne révèle donc aucun jeton.
- **R33** — Deux types : `production` (le QR imprimé sur la table) et `test`, clairement signalé (bandeau « MODE TEST » côté client, mention « TEST » sur le support imprimé). Une table a au plus un jeton actif de chaque type.
- **R34** — **Régénérer** remplace le jeton actif du même type (version + 1) et révoque l'ancien. Les clients déjà installés à table **continuent** : une rotation ne casse rien (§4.1).
- **R35** — **Révoquer** désactive le jeton **et** expire les sessions client ouvertes avec lui. Un QR révoqué ne permet plus de créer de session, donc plus de commande (scénario 17).
- **R36** — La résolution répond **404 identique** pour un jeton inconnu, révoqué ou mal formé. Elle ne révèle rien.
- **R37** — Table hors service ou établissement suspendu : le QR est reconnu, mais l'accès est refusé avec un message clair (`table_unavailable`, `establishment_unavailable`).
- **R38** — Support imprimé : nom de l'établissement, zone, nom de la table, QR (correction d'erreur niveau Q, qui résiste aux taches et à l'usure) et adresse du lien en clair, en guise de lien de secours.

### Sessions client (§4.5)
- **R39** — La résolution d'un QR (`GET /public/qr/{token}`) est **sans effet de bord**. La session client est créée par un appel distinct (`POST /public/qr/{token}/session`). Les aperçus de liens et les robots ne créent donc rien.
- **R40** — Session client : jeton aléatoire dont seul le hash est stocké, dans un cookie `httpOnly`, `SameSite=Lax`, `Secure` en production. Elle est liée à **une table** et au jeton QR utilisé, et rattachée à la session de table ouverte s'il y en a une.
- **R41** — Chaque navigateur a sa propre session client. Deux personnes qui scannent le même QR ont deux sessions indépendantes (scénario 2). Un navigateur qui rescanne la même table conserve sa session.
- **R42** — Une session client expire après `CUSTOMER_SESSION_TTL_MINUTES`, 360 par défaut. Elle expire aussi à la clôture de la session de table (R30) ou à la révocation de son QR (R35).
- **R43** — La table est **toujours** déterminée par le serveur à partir de la session client. Un numéro de table envoyé par le navigateur n'est jamais lu (§4.1).

## 4. Paramètres d'établissement introduits (§19)

| Clé | Valeurs | Défaut |
|---|---|---|
| `tables.allow_shared_sessions` | booléen | `false` |
| `tables.status_after_close` | `available` \| `cleaning` | `available` |

Ces paramètres sont stockés dans `establishments.settings` (JSONB). Ils sont lus et validés par une classe typée avec valeurs par défaut, et modifiables avec `floor.manage`.

## 5. Limites connues à la fin de la Phase 2

| Limite | Traitement prévu |
|---|---|
| Le client voit l'établissement et sa table, mais ne peut pas encore commander : le menu arrive en Phase 3, la commande en Phase 4. L'écran le dit explicitement | Phases 3 et 4 |
| Pas de lien court ni de code de secours lisible à voix haute : l'adresse imprimée est longue (43 caractères de jeton) | À concevoir avec une protection contre la devinette, avant le pilote |
| Pas de plan de salle graphique : la salle est une liste par zone | Phase 6 (« plan des tables ») |
| Réservations : le statut « réservée » se pose à la main, sans module de réservation | V1.1 (§3.2) |
| Limitation de débit par adresse IP (120 requêtes par minute) : dans un lieu très fréquenté où tous les clients passent par le même Wi-Fi, donc la même IP publique, la limite peut être atteinte aux heures de pointe | Valeur ajustable par `RATE_LIMIT_API_PER_MINUTE`, à mesurer pendant le pilote |
| Le statut de table ne passe pas automatiquement à « occupée » à la première commande | Phase 4, selon le paramètre prévu au §5.2 |

## 6. Point d'architecture découvert pendant la Phase 2

Laravel **met en cache l'instance d'un contrôleur sur sa route**. Un service propre à la requête injecté dans le constructeur d'un contrôleur (contexte tenant, permissions mémorisées) survivrait donc d'une requête à l'autre sur un serveur persistant (Octane, tests). Le risque : une fuite de contexte entre établissements.

Les tests d'isolation l'ont révélé. La règle est désormais :
- ces services sont résolus au moment de l'appel, via `$this->tenant()` et `$this->authorizer()` du contrôleur de base, ou par injection de méthode ;
- `tests/Architecture/RequestScopedServicesTest.php` en empêche le retour.
