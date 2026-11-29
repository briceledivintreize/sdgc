# 00 — Audit de l'environnement et du dépôt

> Phase 0 — livrable 1/5 (cahier §0.2) · Réalisé le 29/11/2026 · Référence : `cahier_conception_plateforme_commande_qr_gestion_etablissements.md`

## 1. État du dépôt

| Élément | Constat |
|---|---|
| Contenu du dossier | Uniquement le cahier de conception (59 Ko, 1 867 lignes) et ce dossier `docs/` |
| Code existant | Aucun |
| Dépôt Git | Absent (pas de `.git`) |
| Dépendances, scripts, migrations, tests | Aucun |
| Variables d'environnement | Aucune |
| Emplacement | Dossier `Downloads` du profil utilisateur |

**Conséquence (§0.1 règle 2)** : aucune architecture existante à préserver. La stack cible du §13.2 s'applique telle quelle, sous réserve des contraintes matérielles ci-dessous.

**Recommandation** : déplacer le projet hors de `Downloads` (dossier souvent nettoyé ou synchronisé), par exemple `C:\dev\sgdc`, puis initialiser Git avant la première ligne de code (§0.1 règle 3 : préserver l'historique).

## 2. Poste de développement

| Élément | Valeur | Commentaire |
|---|---|---|
| Système | Windows 11 Pro 10.0.26100 | — |
| Processeur | Intel Core i7-3740QM (2012), 8 threads | Ancien : builds et tests plus lents |
| Mémoire | 7,9 Go (1,2 Go libres au moment de l'audit) | **Contrainte forte** |
| Disque C: libre | 15,1 Go | **Contrainte** : images Docker + navigateurs Playwright ≈ 4 à 6 Go |
| Virtualisation | Activée dans le firmware, SLAT disponible | WSL2 / Hyper-V installables |
| Hyperviseur actif | Non | — |
| WSL | **Non installé** | Docker Desktop ne peut pas démarrer sans lui |

## 3. Outils installés

| Outil | Version | Statut pour le projet |
|---|---|---|
| Git | 2.54.0 | OK (identité globale configurée) |
| PHP | 8.4.27 NTS (WinGet) | OK pour Laravel 13 et Pest 5 (PHP ≥ 8.4) |
| Extensions PHP | bcmath, ctype, curl, dom, fileinfo, gd, intl, mbstring, openssl, pdo_sqlite, sodium, zip… | `pdo_pgsql` et `pgsql` **présentes mais désactivées** dans `php.ini` (lignes 934 et 936) |
| Composer | — | **Absent** |
| Node.js / npm | 24.18.0 / 11.16.0 | OK |
| Docker CLI / Compose | 29.6.2 / 5.3.1 | Installés, mais **moteur arrêté** (WSL2 manquant) |
| PostgreSQL | — | **Absent** |
| Redis | — | **Absent** |

## 4. Versions stables vérifiées le 29/11/2026

Le cahier (§13.2) demande de choisir les versions selon le support officiel au démarrage.

| Composant | Version retenue | Justification |
|---|---|---|
| Laravel | **13.x** (13.44.1) | Version majeure actuelle (sortie le 17/03/2026). Laravel 14 est attendu au T1 2027 et exigera PHP 8.4 : on part directement sur PHP 8.4 pour une montée de version simple |
| PHP | **8.4** | Déjà installé, compatible avec Laravel 13 (8.3–8.5) et Laravel 14 |
| PostgreSQL | **18** (18.7) | Dernière version majeure stable ; la 19 est encore en RC. La 18 fournit `uuidv7()` nativement |
| Laravel Reverb | 1.14 | Compatible Laravel 13 |
| Laravel Sanctum | 4.5 | Compatible Laravel 13 |
| Pest | 5.x (+ plugin Laravel 5.0, Laravel ≥ 13.23) | Exige PHP 8.4, ce qui est notre cas |
| Larastan / Pint | 3.15 / 1.32 | Analyse statique et formatage |
| Vue | 3.5.x | — |
| Vite | 8.x | — |
| Tailwind CSS | 4.3.x | Intégration via `@tailwindcss/vite` |
| Vue Router / Pinia | 5.x / 4.x | — |
| vite-plugin-pwa (Workbox) | 2.x | Service Worker maintenu (§13.2) |
| Vitest / Playwright | 5.x / 1.65 | — |
| TypeScript | **à figer** sur la dernière version supportée par `vue-tsc` | La 7.0 (compilateur natif) vient de sortir : vérifier la compatibilité de `vue-tsc` avant d'adopter la 7 |
| laravel-echo / pusher-js | 2.6 / 8.6 | Client WebSocket pour Reverb |
| QR Codes | chillerlan/php-qrcode 6.x | Génération SVG/PNG côté serveur |
| PDF (planches QR) | barryvdh/laravel-dompdf 3.x | Sans navigateur headless, donc léger |

Les versions exactes seront figées par `composer.lock` et `package-lock.json` lors de l'installation.

## 5. Synthèse

- **Rien à migrer** : on part d'une base vierge, ce qui permet de poser des fondations conformes au cahier dès le départ.
- **Blocage n°1** : le moteur Docker ne démarre pas (WSL2 absent). Il faut l'installer (droits administrateur + redémarrage) ou se passer de Docker en développement.
- **Blocage n°2** : Composer est absent.
- **Blocage n°3** : PostgreSQL est absent ; l'extension PHP `pdo_pgsql` est désactivée.
- **Contrainte n°4** : avec 8 Go de RAM et 15 Go de disque libre, une pile 100 % Docker (WSL2 + PHP + PostgreSQL + Redis + Node + Reverb + worker) sera lente et serrée.

Les options pour lever ces blocages sont détaillées dans [02-blocages-et-risques.md](02-blocages-et-risques.md).

## 6. Mise à jour du 29/11/2026 — décision D1 = option A (native)

| Élément | Action réalisée |
|---|---|
| Composer | 2.11.3 installé dans `%LOCALAPPDATA%\Programs\composer` (installateur officiel, empreinte SHA-384 vérifiée). Le dossier était déjà dans le PATH utilisateur ; un lanceur Git Bash a été ajouté |
| PostgreSQL | 18.7 installé comme service Windows `postgresql-18`, port 5432, sans pgAdmin ni StackBuilder. Le téléchargeur de winget recevait une erreur 403 : l'installateur officiel a été récupéré par curl puis vérifié avec l'empreinte SHA-256 du manifeste winget |
| Identifiants locaux | Générés aléatoirement et stockés dans `%APPDATA%\postgresql\pgpass.conf` (super-utilisateur `postgres`, rôle applicatif `sgdc`) et dans `.env`, qui n'est pas versionné |
| Bases | `sgdc` (développement) et `sgdc_testing` (tests), propriété du rôle `sgdc` |
| PHP | `extension=pdo_pgsql` et `extension=pgsql` activées. Sauvegarde du fichier d'origine : `php.ini.bak-sgdc-20261129` |
| Playwright | Chromium seul installé |
| WSL2 / Docker | Non installés (option A) : l'image Docker sera construite en CI |
