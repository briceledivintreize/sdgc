# 14 — Préproduction minimale : sauvegardes, supervision, HTTPS, sécurité

*Jalon « MVP → pilote » de [03-plan-implementation.md](03-plan-implementation.md). Cahier §17, §18, §23, §25 et Phase 11.*

## 1. Périmètre

Ce document couvre le **socle minimal** exigé avant de recevoir les données d'un établissement réel :

- sauvegardes automatiques, chiffrées, stockées hors du serveur, et **restauration testée** (§23.3) ;
- supervision : état détaillé des composants, alertes, erreurs et requêtes lentes (§18, §23.1) ;
- HTTPS et en-têtes de sécurité, contrôle de la configuration avant démarrage (§17) ;
- audit de sécurité de base : dépendances, revue des exigences du §17 (§22, Phase 11).

Ne sont **pas** couverts ici, et restent à faire en Phase 11 : tests de charge, audit de sécurité externe, guides utilisateurs (§23.4), formation. Le déploiement lui-même n'est **pas** réalisé : il demande un VPS et un domaine (décision D3) et l'autorisation explicite du propriétaire du projet (cahier §0.1).

## 2. Règles

### Sauvegardes (§23.3)

- **R172** — Une **sauvegarde quotidienne** produit :
  - la base complète, au format `pg_dump` personnalisé, prise dans un **instantané cohérent** ;
  - les fichiers de l'application (`storage/app` : images du menu, documents) ;
  - un **manifeste** : date, version des migrations, nombre de lignes par table **dans le même instantané**, taille et empreinte SHA-256 de chaque fichier.

  Base et fichiers sont **chiffrés** (XChaCha20-Poly1305, libsodium) avec `BACKUP_ENCRYPTION_KEY`. Cette clé est conservée **ailleurs que sur le serveur** : sans elle, aucune sauvegarde n'est récupérable. Le manifeste ne contient aucune donnée personnelle.
- **R173** — Les sauvegardes sont écrites sur le disque `backups` (`BACKUP_DISK`). En production, ce disque est un stockage **compatible S3 hors du serveur principal** ; le contrôle de démarrage (R180) refuse un disque local en production.
- **R174** — **Rétention** : les sauvegardes plus anciennes que `BACKUP_RETENTION_DAYS` (14 jours par défaut) sont supprimées, mais les **3 plus récentes réussies** et la **dernière vérifiée** ne le sont jamais.
- **R175** — **Restauration testée** chaque semaine, et à la demande (`sgdc:backup:verify`) :
  1. récupère la sauvegarde et contrôle les empreintes ;
  2. déchiffre la base et les fichiers ;
  3. restaure la base dans une **base dédiée** (`BACKUP_VERIFY_DATABASE`), **jamais** la base de l'application (refus si c'est la même) ;
  4. compare les migrations et le nombre de lignes de **chaque table** au manifeste ;
  5. contrôle l'archive des fichiers.

  Tout écart fait échouer la vérification.
- **R176** — Chaque sauvegarde et chaque vérification sont **journalisées** (`backup_runs` : statut, durée, taille, erreur). Une sauvegarde n'est présentée comme récupérable qu'**après** une vérification réussie (§23.3 : « une sauvegarde non testée ne doit pas être considérée comme une garantie »).
- **R177** — La **restauration réelle** est une procédure manuelle documentée (§4) :
  - mise en maintenance ;
  - récupération et déchiffrement (`sgdc:backup:fetch`) ;
  - restauration dans une nouvelle base, contrôle, bascule.

  Aucune commande n'écrase la base de production.

### Supervision (§18, §23.1)

- **R178** — **État détaillé** : `GET /api/v1/system/health`, réservé à la supervision par un jeton (`Authorization: Bearer <HEALTH_CHECK_TOKEN>`, comparaison à temps constant). Sans jeton valide, la réponse est **404**, comme si la route n'existait pas.

  Contrôles :

  | Contrôle | En échec si |
  |---|---|
  | Base de données | Inaccessible |
  | Cache | Écriture et relecture impossibles |
  | Files de tâches | Tâche en attente depuis plus de 5 min, ou tâche échouée dans les 24 h |
  | Temps réel | Serveur Reverb injoignable |
  | Disque | Moins de 10 % d'espace libre |
  | Ordonnanceur | Aucun battement depuis 5 min |
  | Dernière sauvegarde | Plus de 26 h |
  | Dernière vérification | Plus de 8 jours |

  Réponse : 200 si tout va bien, 503 sinon. Elle ne contient ni secret ni donnée métier. L'état public `GET /api/v1/system/status` reste inchangé.
- **R179** — **Alertes** :
  - `sgdc:health` tourne toutes les 5 minutes ; un état dégradé est journalisé au niveau **critique** ;
  - les journaux critiques partent vers un webhook compatible Slack si `LOG_ALERT_WEBHOOK_URL` est défini ;
  - en conteneur, les journaux sortent en JSON sur la sortie d'erreur.
- **R180** — **Requêtes lentes** : au-delà de `SLOW_REQUEST_MS` (1 000 ms par défaut), une requête est journalisée avec la méthode, la **route nommée**, le statut et la durée. Elle ne contient jamais l'URL brute (qui peut porter un jeton de QR ou de suivi), ni le corps, ni l'IP.

### HTTPS et configuration (§17)

- **R181** — **En-têtes de sécurité** posés par l'application sur toutes ses réponses :
  - `Content-Security-Policy` sans source externe ni script en ligne ;
  - `X-Content-Type-Options: nosniff` et `X-Frame-Options: DENY` ;
  - `Referrer-Policy: strict-origin-when-cross-origin` et `Permissions-Policy` restrictive ;
  - `Strict-Transport-Security` en HTTPS.

  Le reverse proxy (Caddy) gère les certificats et ne pose ces en-têtes que s'ils manquent (fichiers statiques).
- **R182** — **Contrôle avant démarrage** (`sgdc:preflight`), exécuté par le conteneur en production, qui **refuse de démarrer** en cas d'erreur :
  - `APP_DEBUG` activé, `APP_KEY` absente, `APP_URL` non HTTPS ;
  - cookie de session non sécurisé ;
  - mot de passe de base ou de Redis vide ;
  - clé de sauvegarde absente ou invalide, ou disque de sauvegarde local ;
  - jeton de supervision absent ou trop court (moins de 32 caractères) ;
  - files en mode `sync`.

  Les autres points (journalisation en `debug`, alerte non configurée…) sont des **avertissements**.

### Audit de sécurité de base

- **R183** — La CI échoue si `composer audit` signale une vulnérabilité, ou si `npm audit --omit=dev` en signale une de niveau élevé ou critique.
- **R184** — La revue des exigences du §17 est tenue à jour (§5), avec les **écarts connus**. Un écart n'est jamais présenté comme couvert.

## 3. Configuration

| Variable | Rôle | Défaut |
|---|---|---|
| `BACKUP_DISK` | Disque des sauvegardes (`backups-local` ou `backups-s3`) | `backups-local` |
| `BACKUP_ENCRYPTION_KEY` | Clé de 32 octets en base64 (`php artisan sgdc:backup:key`) | — |
| `BACKUP_RETENTION_DAYS` | Rétention | `14` |
| `BACKUP_VERIFY_DATABASE` | Base dédiée à la vérification | `sgdc_restore_check` |
| `BACKUP_PG_BIN_DIR` | Dossier de `pg_dump` et `pg_restore` (vide : dans le `PATH`) | — |
| `BACKUP_S3_*` | Point d'accès, région, compartiment, clés du stockage compatible S3 | — |
| `HEALTH_CHECK_TOKEN` | Jeton de la supervision (au moins 32 caractères) | — |
| `LOG_ALERT_WEBHOOK_URL` | Webhook d'alerte (Slack ou compatible) | — |
| `SLOW_REQUEST_MS` | Seuil des requêtes lentes | `1000` |

## 4. Procédures

### 4.1 Premier déploiement (staging, puis production)

À faire **uniquement avec l'autorisation explicite** du propriétaire du projet (cahier §0.1).

1. **Serveur** : VPS Linux avec Docker et Docker Compose. Ports 80 et 443 ouverts, SSH par clé, pare-feu actif. Le nom de domaine pointe vers le serveur (`APP_DOMAIN`).
2. **Configuration** : copier `.env.example` en `.env` sur le serveur (jamais dans le dépôt), puis renseigner :
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `APP_KEY` (`php artisan key:generate --show`) ;
   - `SESSION_SECURE_COOKIE=true` et `SESSION_ENCRYPT=true` ;
   - `CACHE_STORE`, `QUEUE_CONNECTION` et `SESSION_DRIVER` sur `redis` ;
   - mots de passe de la base et de Redis ;
   - variables Reverb ;
   - `BACKUP_*` (disque `backups-s3`) ;
   - `HEALTH_CHECK_TOKEN` et `LOG_ALERT_WEBHOOK_URL` ;
   - `LOG_STACK=stderr`, `LOG_LEVEL=info`, `LOG_STDERR_FORMATTER=Monolog\Formatter\JsonFormatter`.
3. **Contrôle** : `docker compose run --rm app php artisan sgdc:preflight`. Aucune erreur ne doit rester ; le conteneur refuse de démarrer sinon (R182).
4. **Démarrage** :
   - `docker compose up -d --build` ;
   - puis `docker compose run --rm app php artisan migrate --force` : migrations explicites, jamais automatiques.
5. **Sauvegarde initiale et restauration de contrôle** :
   - `docker compose run --rm app php artisan sgdc:backup:run`, puis `sgdc:backup:verify`, réussies toutes les deux ;
   - **sans ce double succès, le pilote ne commence pas.**
6. **Supervision externe** (par exemple Uptime Kuma, ou tout service capable d'un appel HTTP avec en-tête) :
   - `GET https://<domaine>/api/v1/system/health` avec `Authorization: Bearer <HEALTH_CHECK_TOKEN>`, toutes les minutes ;
   - alerte si la réponse n'est pas 200. Surveiller aussi `/up` sans jeton (disponibilité brute).
7. **Vérifier HTTPS** :
   - certificat valide ;
   - redirection HTTP → HTTPS ;
   - en-têtes de sécurité présents (`curl -I https://<domaine>/pro/connexion`).

### 4.2 Base de restauration de contrôle

L'image PostgreSQL la crée au premier démarrage (`docker/postgres/init`). Sur un volume **existant**, il faut la créer une fois :

```
docker compose exec postgres psql -U "$DB_USERNAME" -d "$DB_DATABASE" -c 'CREATE DATABASE sgdc_restore_check'
```

### 4.3 Restauration réelle (incident)

1. **Prévenir** les établissements, puis passer l'application en maintenance : `docker compose run --rm app php artisan down`.
2. **Choisir la sauvegarde** : `php artisan sgdc:backup:list`. Préférer la plus récente **vérifiée**.
3. **Récupérer et déchiffrer** : `php artisan sgdc:backup:fetch <sauvegarde> /tmp/restauration`. La commande contrôle les empreintes ; un fichier altéré est refusé.
4. **Restaurer dans une nouvelle base**, sans écraser l'ancienne, qui reste disponible pour enquête :
   ```
   createdb sgdc_restauree
   pg_restore --no-owner --no-privileges --exit-on-error --single-transaction -d sgdc_restauree /tmp/restauration/database.dump
   ```
5. **Restaurer les fichiers** : décompresser `files.zip` dans le volume `storage` (`storage/app`).
6. **Basculer** : pointer `DB_DATABASE` sur `sgdc_restauree`, redémarrer, puis lancer `php artisan sgdc:health`.
7. **Contrôler** : connexion, menu public, une commande de test, les rapports du jour.
8. **Sortir de maintenance** (`php artisan up`), puis **supprimer** `/tmp/restauration` : elle contient des données réelles.

Les commandes passées depuis la sauvegarde restaurée sont perdues côté serveur : l'écart se reconstitue à partir des tickets papier ou de la caisse (mode de secours, §25.15).

### 4.4 Clé de chiffrement

La clé `BACKUP_ENCRYPTION_KEY` doit exister **en deux endroits** : sur le serveur, et dans un coffre hors du serveur (gestionnaire de mots de passe du propriétaire). Si on change de clé, les anciennes sauvegardes restent chiffrées avec l'ancienne : conserver l'ancienne clé jusqu'à leur expiration (R174).

## 5. Revue des exigences du §17

| Exigence | État | Où |
|---|---|---|
| Mots de passe hachés (algorithme moderne) | **Couvert** | bcrypt (défaut Laravel) |
| CSRF, XSS, injections SQL | **Couvert** | Sanctum SPA + CSRF ; Vue échappe tout, aucun `v-html` ; requêtes paramétrées, expressions SQL brutes uniquement littérales ; CSP (R181) |
| Validation stricte des entrées | **Couvert** | validation serveur de chaque route |
| Limitation des tentatives et du spam | **Couvert** | connexion (R3), commandes, demandes, chat, exports, limiteur global de l'API |
| Sessions sécurisées | **Couvert en production** | cookie `Secure` exigé (R182), `HttpOnly`, `SameSite=Lax` ; chiffrement recommandé (avertissement) |
| Permissions côté serveur | **Couvert** | `Authorizer` sur chaque action, testé |
| Isolation multi-tenant | **Couvert** | `IsolationTest` sur chaque route d'établissement |
| Rotation et révocation des jetons QR | **Couvert** | R34, R35 |
| TLS en production | **Couvert** | Caddy (Let's Encrypt), HSTS, `APP_URL` en HTTPS exigé |
| Secrets hors du dépôt | **Couvert** | `.env` ignoré, contrôle avant chaque commit |
| Sauvegardes automatiques | **Couvert, à valider sur le serveur réel** | R172 à R177 ; le stockage S3 réel reste à brancher (D3) |
| Journalisation des actions sensibles | **Couvert** | `audit_logs` |
| Protection des exports | **Couvert** | R171 |
| Politique de conservation des données | **Couvert** | décision D7 ; [15-donnees-personnelles.md](15-donnees-personnelles.md) R185 à R190 (durées à confirmer au regard du droit togolais) |
| Suppression / anonymisation | **Couvert** | anonymisation quotidienne après 90 jours, purge des sessions après 30 jours ; demande d'effacement individuelle encore manuelle (docs/15 §3) |
| Doubles commandes, doubles paiements | **Couvert** | clés d'idempotence (R75, R135) |
| Idempotence des webhooks et synchronisations | **Sans objet à ce jour** | aucun webhook entrant ; synchronisation Edge en Phase 10 |
| Sessions expirées | **Couvert** | sessions client à durée de vie (R40) ; 401 gérés par les interfaces |
| Données de carte bancaire | **Couvert** | jamais saisies : paiements manuels, aucun prestataire intégré |
| Données client minimales | **Couvert** | nom et téléphone facultatifs (D4) |

Durcissements faits pendant cette revue :
- routes `/storage/{path}` (lecture et dépôt par URL signée) désactivées, car inutilisées ;
- `X-Powered-By` retiré des réponses ;
- documentation de l'API (`/docs/api`) réservée à l'environnement local (comportement de Scramble, vérifié).

## 6. Tests

| Fichier | Ce qu'il vérifie |
|---|---|
| `tests/Feature/Operations/BackupTest.php` | Sauvegarde réelle (`pg_dump`) puis restauration réelle (`pg_restore`) dans `sgdc_restore_check`, identique table par table ; contenu chiffré ; base de contrôle vidée après ; sauvegarde altérée, mauvaise clé, base de l'application, clé absente : refusées et alertées ; récupération déchiffrée ; rétention |
| `tests/Feature/Operations/BackupCipherTest.php` | Aller-retour (vide, un bloc, plusieurs blocs) ; octet modifié, bloc final retiré, données ajoutées, autre clé, faux fichier : refusés |
| `tests/Feature/Operations/HealthTest.php` | 404 sans jeton valide ; contrôles en défaut ; aucun secret ; 200 quand tout va bien ; sauvegarde trop ancienne ; worker arrêté, tâches en échec ; alerte critique ; battement de l'ordonnanceur |
| `tests/Feature/Operations/PreflightAndHeadersTest.php` | Configuration sûre acceptée ; chaque erreur bloquante détectée ; en-têtes et CSP sur pages et API ; HSTS en HTTPS seulement ; temps réel autorisé dans la CSP ; routes `/storage` absentes ; requête lente journalisée sans URL ni jeton |
| `tests/e2e/preprod-security.spec.ts` | Dans un vrai navigateur, la CSP ne bloque rien : menu, commande, suivi en direct, tableau des commandes en direct, service worker |

La CI installe `postgresql-client-18`, crée la base de contrôle, et exécute `composer audit` et `npm audit`. Elle construit aussi l'image Docker avec `pg_dump` (R183).

## 7. Limites connues

- **Aucun déploiement n'est fait** : VPS, domaine et stockage S3 dépendent de D3. Le disque `backups-s3` est configuré mais n'a pas encore été essayé sur un vrai compartiment. Le premier déploiement de staging doit le valider (§4.1, étape 5).
- La restauration de contrôle tourne sur le **même serveur** de base de données que la production : elle prouve que la sauvegarde est restaurable, pas qu'un serveur neuf est opérationnel. Un exercice de restauration sur une machine vierge est à faire avant le pilote, puis chaque trimestre.
- Les journaux d'erreurs partent sur la sortie d'erreur et, pour le niveau critique, vers le webhook. Aucun outil de suivi d'erreurs (type Sentry) n'est intégré : le choix reste ouvert, sans dépendance imposée (§25.14).
- La latence est suivie par les requêtes lentes, sans métrique agrégée (percentiles). À compléter lors des tests de charge (Phase 11).
- Pas de tests de charge ni d'audit de sécurité externe à ce stade (Phase 11).
- Conservation et anonymisation des données : décidées (D7) et en place (docs/15). Restent la demande d'effacement individuelle et la confirmation juridique des durées.
