# 12 — PWA et robustesse réseau : mode dégradé (niveau A)

> Phase 8 (cahier §12.1, §12.2 niveau A, §16.1, §18, §21.3, §23.4, §25.2, §25.9 ; scénario 8).
> Règles numérotées à la suite de [11-finance.md](11-finance.md).

## 1. Ce que couvre cette phase, et ce qu'elle ne couvre pas

Le cahier distingue trois niveaux (§12.2). Cette phase réalise le **niveau A : PWA avec cache**.

| Niveau | État après la Phase 8 |
|---|---|
| A — PWA avec cache | **Réalisé** : applications installables, coquille et menu disponibles hors ligne, panier conservé, état de connexion affiché, renvoi manuel sans doublon |
| B — Serveur Edge sur le réseau local | **Non réalisé** : Phase 10, après un prototype réseau (§12.3). C'est le seul mode hors ligne qui permet de **prendre** des commandes sans Internet |
| C — Cloud connecté | Fonctionnement nominal (Phases 1 à 7) |

**Sans serveur joignable, aucune commande ne peut être prise ni confirmée** (§12.2, limite du niveau A). L'application le dit au lieu de le cacher.

## 2. Règles

### Installation (§12.2, §16.1)
- **R146** — Deux applications installables, chacune avec son manifeste, son icône et son service worker :
  - **client** : portée `/`. Une fois installée, elle s'ouvre sur `/q`, qui invite à scanner le QR Code de la table et liste les commandes récentes de l'appareil ;
  - **pro** : portée `/pro/`, ouverture sur `/pro/`.

  Le service worker ne s'active qu'en contexte sécurisé : HTTPS, ou `localhost` / `127.0.0.1` en développement (B6).
- **R147** — Les ressources de l'application sont **pré-cachées** à l'installation, d'après le manifeste de build de Vite : seulement celles de l'application concernée, jamais le code pro chez le client. Chaque nouveau build crée un nouveau cache, et l'ancien est supprimé à l'activation. Aucune ressource externe n'est chargée (§12).

### Ce qui reste disponible sans réseau (niveau A)
- **R148** — **Pages** : la navigation passe d'abord par le réseau (4 secondes au plus). Sans réponse, la coquille en cache s'affiche, puis chaque écran dit lui-même ce qu'il ne peut pas charger.
- **R149** — **Menu** : le dernier menu reçu **pour cette table** reste consultable. Il est rangé par jeton de QR Code, pour qu'un menu ne s'affiche jamais à une autre table. Hors ligne, il porte la mention « Menu enregistré à HH:MM ». Les photos déjà vues restent visibles, dans la limite de 60.
- **R150** — **Suivi et « mes commandes »** : le dernier état reçu reste visible, avec son heure ; les données restent sur l'appareil du client. Le lien de chaque commande passée est gardé sur l'appareil 24 heures, pour pouvoir la retrouver depuis `/q`.
- **R151** — **Panier** : conservé dans le navigateur, par table (R70), y compris après fermeture de l'onglet.
- **R152** — Les **requêtes qui modifient des données** (commande, paiement, actions du personnel) ne sont **jamais** mises en cache ni rejouées par le service worker. L'**espace pro** ne met aucune donnée en cache : il affiche la dernière donnée reçue et l'indicateur de connexion (R102).

### Aucune fausse confirmation (scénario 8, §25.2)
- **R153** — Une commande n'est présentée comme **reçue** qu'après la réponse du serveur, avec son numéro. Sans réponse, l'écran affiche « Votre commande n'a PAS été envoyée » et propose de réessayer (R75).
- **R154** — **File locale contrôlée** : la commande en attente reste sur l'appareil avec sa **clé d'idempotence**. Elle n'est renvoyée **que par le client lui-même** : il n'y a **aucun envoi automatique en arrière-plan** (docs/01 §11), car le client a pu quitter la table entre-temps.
  - À la reconnexion, l'écran l'annonce et invite à renvoyer.
  - Même si la page a été rechargée, l'écran signale qu'un envoi précédent n'a pas été confirmé.
  - Si la première tentative était en fait arrivée, le renvoi avec la même clé redonne **la même commande**, sans doublon.

  Le paiement à la caisse suit la même logique (R135).
- **R155** — **Bandeau de connexion** (client) : il est toujours visible quand l'appareil est hors ligne et dit ce que cela implique (menu peut-être ancien, commande impossible), puis annonce le retour de la connexion. Le badge « En ligne / Serveur injoignable / Hors ligne » de la Phase 0 reste affiché.
- **R156** — **Personnel** : hors ligne, les boutons d'action restent visibles. Une action tentée sans réseau affiche « le serveur est injoignable : rien n'a été enregistré » (Phase 0), et l'écran se resynchronise au retour (R102). Aucune action n'est mise en file pour plus tard : l'état aurait pu changer entre-temps, par exemple une commande annulée par un collègue.

## 3. Limites du mode dégradé (§23.4)

Cette section est destinée à l'établissement et au support.

- Sans Internet, **les clients ne peuvent pas commander** et **le personnel ne reçoit rien** : le Cloud est injoignable. Seul le serveur Edge (Phase 10) lèvera cette limite.
- Le menu affiché hors ligne est celui du dernier passage du téléphone : prix et disponibilités ont pu changer depuis. À l'envoi, le serveur recalcule tout (R73).
- Un téléphone qui n'a jamais ouvert le menu n'a rien en cache.
- iOS : l'installation passe par « Sur l'écran d'accueil », et le cache peut être vidé par le système si l'application n'est pas utilisée.
- Pour tester la PWA sur un vrai téléphone du réseau local, il faut HTTPS (B6).
- **Procédure de secours** recommandée à l'établissement (§25.15) : prise de commande papier et encaissement manuel pendant la coupure, puis saisie a posteriori par le personnel.

## 4. Mise en œuvre

- **Service worker unique** : `public/sw.js`, enregistré deux fois (`?app=client`, portée `/` ; `?app=pro`, portée `/pro/`). Le paramètre `v` est le nom du fichier d'entrée du build : chaque déploiement installe le nouveau service worker et supprime l'ancienne coquille.
  **[Précision]** `vite-plugin-pwa` (docs/01 §11) n'est pas utilisé. Un service worker écrit à la main, d'environ 150 lignes, lit le manifeste de build de Vite, sans dépendance supplémentaire. On voit ainsi exactement ce qui est mis en cache, et ce qui ne l'est jamais (R152).
- **Stratégies de cache** :

  | Ressource | Stratégie | Application |
  |---|---|---|
  | Pages (navigation) | réseau d'abord (4 s), puis coquille en cache | client et pro |
  | Ressources de build (`/build/assets/`) | cache d'abord | client et pro |
  | Menu et « mes commandes » | réseau d'abord (6 s), puis dernière réponse, rangée par table et marquée de son heure | client |
  | Suivi d'une commande | réseau d'abord, puis dernière réponse marquée de son heure | client |
  | Photos (`/media/`) | cache d'abord, 60 au plus | client |
  | Tout le reste, et toute requête qui modifie des données | réseau uniquement, jamais en cache | client et pro |

- **Indicateur de connexion et session** *(correction du 01/12/2026)* : le badge interroge `GET /api/v1/system/status` toutes les 30 s. Cette route, comme `system/health`, ne démarre **aucune session** et ne pose **aucun cookie** (middleware Sanctum « stateful » retiré). Sinon, une réponse partie avec l'ancienne session pendant une connexion ou une inscription écrasait le cookie de la nouvelle : l'utilisateur se retrouvait déconnecté aussitôt. Le service worker avait le même défaut : il met la coquille (`/pro/`, `/q`) en cache à son installation, juste après le premier chargement. Il la demande désormais **sans cookie** (`credentials: 'omit'`), car la coquille n'a besoin d'aucune session. Ce défaut rare et intermittent est couvert par `tests/Feature/Api/SystemStatusTest.php` et `tests/Feature/Pwa/PwaTest.php`.
- **Manifestes** : `public/manifest-client.json` et `public/manifest-pro.json`, avec des icônes PNG de 192 et 512 px, en version « maskable » comprise (`public/icons/`). Caddy les sert avec `Cache-Control: no-cache`, comme `sw.js`.
- **Écrans** :
  - le client voit un bandeau hors ligne puis « Connexion rétablie », « Menu enregistré à HH:MM » et le dernier état de sa commande avec son heure ;
  - le panier signale un envoi non confirmé, même après un rechargement, et invite à renvoyer quand le réseau revient ;
  - l'accueil `/q` invite à scanner le QR Code et liste les commandes récentes de l'appareil.

## 5. Tests

- Pest, `tests/Feature/Pwa/PwaTest.php` : accueil `/q` et manifestes reliés, manifestes et icônes valides (192 et 512 px, « maskable »), service worker sans cache des requêtes qui modifient des données ni envoi différé.
- Vitest, `resources/js/client/recentOrders.spec.ts` : commandes récentes gardées 24 heures, sans doublon, robustes à un stockage corrompu.
- Playwright, `tests/e2e/phase8-offline.spec.ts`, avec le mode hors ligne simulé :
  - **scénario 8** (téléphone) : menu servi depuis le cache et annoncé comme tel. La commande échoue, **sans numéro de commande**. L'envoi non confirmé est signalé, y compris après un rechargement. Rien ne part tout seul au retour du réseau, et le renvoi par le client donne **une seule** commande ;
  - espace pro (tablette) : manifeste, service worker de portée `/pro/`, ouverture hors ligne qui affiche « Hors ligne » au lieu d'une page d'erreur ;
  - **scénario E2E principal du §21.3**, étapes 1 à 13, **en mobile et en tablette**.

## 6. Critères de livraison du MVP (§21.4)

État au terme de la Phase 8. C'est le jalon « MVP → pilote » de docs/03.

| Critère du §21.4 | État | Vérification |
|---|---|---|
| Le parcours QR → commande → préparation → livraison fonctionne de bout en bout | ✅ | `phase8-offline.spec.ts` (§21.3, mobile et tablette), `phase5-operations`, `phase6-service` |
| La table est automatiquement détectée | ✅ | R43 ; `phase2-floor-qr`, `phase4-orders` |
| Les commandes ne sont pas dupliquées | ✅ | R75, R154 ; scénario 7 (`phase4-orders`) et scénario 8 (`phase8-offline`) |
| Les postes reçoivent les bons articles | ✅ | Scénario 3 (`phase5-operations`, `PreparationTest`) |
| Les permissions sont appliquées côté serveur | ✅ | Tests de permission par action, `IsolationTest` (chaque route d'établissement) |
| Les totaux sont recalculés côté serveur | ✅ | R73 ; prix envoyés par le navigateur ignorés (`SubmitOrderTest`) |
| Les commandes restent historisées | ✅ | Fil de la commande (R108), journal `sync_events`, audit |
| Les tableaux de bord utilisent des données réelles | ✅ | R144, R145 ; `ReportTest`, `phase7-finance` |
| Les erreurs réseau sont gérées honnêtement | ✅ | R153 à R156 ; indicateurs de connexion (R102) |
| Les tests critiques passent | ✅ | Suites Pest, Vitest et Playwright au vert, en local et en CI |
| L'installation et la configuration sont documentées | ✅ | `README.md`, `docs/04-variables-et-services.md`, `compose.yaml` |

**Avant le pilote dans un établissement réel** (docs/03, jalon) : il faut un socle minimal de préproduction, qui n'est **pas encore réalisé** :
- sauvegardes testées par une restauration ;
- supervision des erreurs ;
- HTTPS sur le domaine ;
- audit de sécurité de base.

Il faut aussi les réponses aux décisions encore ouvertes : pays, devise et taxes (D2), hébergement et domaine (D3).

