# 04 — Variables d'environnement et services externes

> Phase 0 — livrable 5/5 (cahier §0.2, §0.1 règle 6, §23) · 29/11/2026
> Aucune valeur secrète ne figure ici ni dans le dépôt. Ce document servira de base au fichier `.env.example` créé avec le squelette.

## 1. Variables d'environnement

Légende :
- Obligatoire : **O** = toujours ; **P** = production seulement ; **—** = facultatif.
- **🔒** = secret, à ne jamais versionner.

### Application

| Variable | Exemple / défaut | Oblig. | Rôle |
|---|---|---|---|
| `APP_NAME` | `SGDC` | O | Nom affiché |
| `APP_ENV` | `local` \| `testing` \| `staging` \| `production` | O | Environnement (§23.2) |
| `APP_KEY` 🔒 | généré par `php artisan key:generate` | O | Chiffrement Laravel |
| `APP_DEBUG` | `true` en local, **`false` en production** | O | — |
| `APP_URL` | `https://app.exemple.com` | O | URL publique, base des QR Codes |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `fr` / `en` | O | Langue initiale française (en-tête du cahier) |
| `APP_TIMEZONE` | `UTC` | O | Stockage en UTC ; chaque établissement a son propre fuseau (§19) |

### Spécifiques à la plateforme

| Variable | Exemple / défaut | Oblig. | Rôle |
|---|---|---|---|
| `APP_NODE_ROLE` | `cloud` \| `edge` | O | Rôle du nœud (architecture §1.2) |
| `APP_NODE_ID` | UUID | O | Identifiant d'origine des événements (§12.4) |
| `QR_PUBLIC_BASE_URL` | `https://app.exemple.com/q` | O | Préfixe encodé dans les QR imprimés. Il doit rester **stable** dans le temps |
| `CUSTOMER_SESSION_TTL_MINUTES` | `360` | — | Durée de vie d'une session client |
| `IDEMPOTENCY_KEY_TTL_HOURS` | `48` | — | Conservation des clés d'idempotence |
| `RATE_LIMIT_PUBLIC_ORDERS_PER_MINUTE` | `10` | — | Anti-abus sur la création de commandes (§17) |
| `RATE_LIMIT_PUBLIC_REQUESTS_PER_MINUTE` | `5` | — | Anti-spam sur les demandes et messages |
| `RATE_LIMIT_SHARED_IP_FACTOR` | `10` | — | Plafond par adresse IP = limite × facteur : tous les téléphones d'un Wi-Fi partagent une adresse ; les limites visent chaque téléphone ([18-tests-de-charge.md](18-tests-de-charge.md)) |
| `DEFAULT_CURRENCY` | `XAF` (selon D2) | — | Devise proposée à la création d'un établissement |
| `DEFAULT_ESTABLISHMENT_TIMEZONE` | `Africa/Douala` (selon D2) | — | Fuseau proposé par défaut |

### Base de données

| Variable | Exemple | Oblig. |
|---|---|---|
| `DB_CONNECTION` | `pgsql` | O |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `5432` | O |
| `DB_DATABASE` | `sgdc` | O |
| `DB_USERNAME` | `sgdc` | O |
| `DB_PASSWORD` 🔒 | — | O |
| `DB_SSLMODE` | `prefer` en local, `require` si la base est distante | P |

### Cache, files, sessions

| Variable | Local (option A) | Production | Oblig. |
|---|---|---|---|
| `CACHE_STORE` | `database` | `redis` | O |
| `QUEUE_CONNECTION` | `database` | `redis` | O |
| `SESSION_DRIVER` | `database` | `redis` | O |
| `SESSION_SECURE_COOKIE` | `false` | `true` | P |
| `SESSION_DOMAIN` | — | `app.exemple.com` | P |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:8000` | `app.exemple.com` | O |
| `REDIS_HOST` / `REDIS_PORT` | — | `redis` / `6379` | P |
| `REDIS_PASSWORD` 🔒 | — | — | P |

### Temps réel (Reverb)

| Variable | Exemple | Oblig. |
|---|---|---|
| `BROADCAST_CONNECTION` | `reverb` | O |
| `REVERB_APP_ID` | généré | O |
| `REVERB_APP_KEY` | généré (public, transmis au navigateur) | O |
| `REVERB_APP_SECRET` 🔒 | généré | O |
| `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | adresse de **publication**, utilisée par l'application. Local : `127.0.0.1` / `8080` / `http` ; Docker : `reverb` / `8080` / `http` | O |
| `REVERB_PUBLIC_HOST` / `REVERB_PUBLIC_PORT` / `REVERB_PUBLIC_SCHEME` | adresse vue par le **navigateur**, si elle diffère. Production : le domaine public / `443` / `https` (Caddy relaie `/app/*` vers Reverb) | F |
| `REVERB_SERVER_HOST` / `REVERB_SERVER_PORT` | écoute du serveur Reverb (`0.0.0.0` / `8080`) | F |
| `REVERB_ALLOWED_ORIGINS` | origines autorisées, séparées par des virgules ; par défaut l'hôte de `APP_URL` | F |

**[Précision Phase 5]** Aucune variable `VITE_` n'est utilisée pour le temps réel. La clé publique et l'adresse sont transmises **à l'exécution**, par une balise `<meta name="sgdc-realtime">` que le serveur pose dans la page. La même image sert ainsi en staging, en production et sur l'Edge (docs/01 §13). Le secret n'est jamais transmis.

Sans Reverb (`BROADCAST_CONNECTION=log`), les écrans s'actualisent toutes les 15 secondes et l'indiquent. Pour le temps réel en local : renseigner les variables ci-dessus, puis lancer `php artisan reverb:start`.

### E-mail (invitations, réinitialisation de mot de passe)

| Variable | Local | Production | Oblig. |
|---|---|---|---|
| `MAIL_MAILER` | `log` | `smtp` | O |
| `MAIL_HOST` / `MAIL_PORT` | — | fournisseur SMTP | P |
| `MAIL_USERNAME` | — | fournisseur SMTP | P |
| `MAIL_PASSWORD` 🔒 | — | fournisseur SMTP | P |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | `no-reply@exemple.com` | — | O |

### Stockage des médias

| Variable | Local | Production | Oblig. |
|---|---|---|---|
| `FILESYSTEM_DISK` | `public` | `s3` (ou `public` sur volume persistant) | O |
| `AWS_ACCESS_KEY_ID` 🔒, `AWS_SECRET_ACCESS_KEY` 🔒 | — | si S3 | — |
| `AWS_DEFAULT_REGION`, `AWS_BUCKET` | — | si S3 | — |
| `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT` | — | si compatible S3 hors AWS | — |

### Journaux, supervision, sauvegardes

| Variable | Exemple | Oblig. |
|---|---|---|
| `LOG_CHANNEL` / `LOG_STACK` | `stack` / `stderr` en conteneur | O |
| `LOG_LEVEL` | `debug` en local, `info` en production | O |
| `LOG_STDERR_FORMATTER` | `Monolog\Formatter\JsonFormatter` en production (journaux structurés, §13.2) | P |
| `LOG_ALERT_WEBHOOK_URL` 🔒 | webhook compatible Slack : alertes critiques (docs/14 R179) | P |
| `SLOW_REQUEST_MS` | `1000` (docs/14 R180) | — |
| `HEALTH_CHECK_TOKEN` 🔒 | 32 caractères ou plus : `GET /api/v1/system/health` (docs/14 R178) | P |
| `BACKUP_DISK` | `backups-local` (essais) ou `backups-s3` (production, exigé) | P |
| `BACKUP_ENCRYPTION_KEY` 🔒 | `php artisan sgdc:backup:key` ; copie conservée hors du serveur | P |
| `BACKUP_RETENTION_DAYS` | `14` | — |
| `BACKUP_VERIFY_DATABASE` | `sgdc_restore_check` : base de restauration de contrôle | P |
| `BACKUP_PG_BIN_DIR` | dossier de `pg_dump` 18 (vide : `PATH`) | — |
| `BACKUP_S3_ENDPOINT`, `_REGION`, `_BUCKET`, `_ROOT`, `_PATH_STYLE` | stockage compatible S3 des sauvegardes | P |
| `BACKUP_S3_KEY` / `BACKUP_S3_SECRET` 🔒 | identifiants de ce stockage | P |

| `DATA_RETENTION_CUSTOMER_DAYS` | `90` : anonymisation des données des clients (docs/15 R185, minimum 7) | — |
| `DATA_RETENTION_SESSION_DAYS` | `30` : purge des sessions client (docs/15 R187, minimum 7) | — |

Détails, procédures et contrôles : [14-preproduction.md](14-preproduction.md) et [15-donnees-personnelles.md](15-donnees-personnelles.md).

### Phases ultérieures (non créées avant la phase concernée)

| Variable | Phase | Rôle |
|---|---|---|
| `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` 🔒 | V1.1 | Notifications push Web (clés générées localement, sans fournisseur) |
| `PAYMENT_PROVIDER_*` 🔒 | V2 | Selon le fournisseur retenu (§9.2) |
| `SMS_PROVIDER_*` 🔒 / `WHATSAPP_*` 🔒 | Ultérieure | SMS ou WhatsApp en option (§8.1) |
| `EDGE_CLOUD_SYNC_URL`, `EDGE_NODE_TOKEN` 🔒 | 10 | Synchronisation entre l'Edge et le Cloud (après le prototype, R191) |
| `EDGE_TLS`, `EDGE_HOST`, `EDGE_DNS_API_TOKEN` 🔒, `CADDY_DNS_MODULE` | 10, prototype | Stratégie d'accès au serveur local, nom résolu par le DNS du Wi-Fi, jeton DNS (stratégie A), module DNS de Caddy : voir `.env.edge.example` et [16-edge-prototype-reseau.md](16-edge-prototype-reseau.md) |

## 2. Services externes

### Nécessaires au MVP

| Service | Usage | Quand | Coût indicatif | Remarque |
|---|---|---|---|---|
| Forge Git + CI | Code, revues, CI | Phase 0 (D3) | Gratuit au départ | Défaut proposé : GitHub + GitHub Actions |
| VPS Linux | Hébergement staging et production (§23.1) | Avant le pilote | Payant | Hostinger envisageable (§23.1). Viser au moins 4 Go de RAM pour PostgreSQL + Redis + PHP + Reverb |
| Nom de domaine + DNS | URL des QR Codes, HTTPS | Avant l'impression des QR de production | Faible | **Le domaine ne doit plus changer** une fois les QR imprimés |
| Certificats TLS | HTTPS (§17) | Avec le VPS | Gratuit | Let's Encrypt, via Caddy |
| Fournisseur SMTP | Invitations, mots de passe | Phase 1 en staging | Faible / gratuit | En local, `MAIL_MAILER=log` : aucun envoi réel |
| Stockage de sauvegardes hors serveur | Sauvegardes chiffrées (§23.3) | Avant le pilote | Faible | Distinct du VPS principal |

### Facultatifs

| Service | Usage | Remarque |
|---|---|---|
| Stockage objet compatible S3 | Images du menu | Sinon, volume local persistant ; l'abstraction est prévue |
| Suivi d'erreurs | Supervision (§13.2, §18) | Hébergé ou auto-hébergé ; données personnelles filtrées |
| Monitoring de disponibilité | Alertes (§18) | — |

### Ultérieurs (hors MVP, aucune simulation)

| Service | Version | Condition d'activation (§9.2) |
|---|---|---|
| Paiement en ligne (carte) | V2 | Prestataire certifié ; jamais de stockage de données de carte (§17) |
| Mobile Money | V2 | Choix des opérateurs, devises, frais, webhooks idempotents, obligations locales |
| SMS / WhatsApp | Ultérieure | Coûts et règles de consentement (§8.1) |
| Matériel Edge (mini-PC) | V2 | Après le prototype réseau (§12.3) |
| Imprimantes de tickets | V1.1 | Tests sur le matériel réel (§25.12) |

## 3. Outils à installer sur le poste (selon D1)

**Option A — recommandée**
- `winget install Composer.Composer`
- PostgreSQL 18 (installeur Windows) ; décommenter `extension=pdo_pgsql` et `extension=pgsql` dans le `php.ini` de PHP 8.4
- `npx playwright install chromium` (Chromium seul, pour économiser le disque)

**Option B**
- `wsl --install` (droits administrateur + redémarrage), puis lancement de Docker Desktop
- Projet cloné dans le système de fichiers WSL, pour de bonnes performances
