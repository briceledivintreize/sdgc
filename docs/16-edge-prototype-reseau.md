# 16 — Phase 10, étape 1 : prototype réseau du mode Edge

*Cahier §12 (mode hors ligne, niveau B), §14.8, §22 Phase 10, §25.9 ; [03-plan-implementation.md](03-plan-implementation.md) Phase 10 ; risques R9 et R17 de [02-blocages-et-risques.md](02-blocages-et-risques.md).*

## 1. Pourquoi un prototype d'abord

Le cahier est explicite : « faire un prototype technique avant de promettre le mode Edge à grande échelle » (§12.3). Un QR Code imprimé ne peut pas basculer de lui-même vers une adresse locale. Les questions qui décident de toute l'architecture sont **matérielles** :

- le nom encodé dans le QR est-il résolu vers le serveur local par le Wi-Fi du lieu ?
- un certificat HTTPS valide est-il possible pour ce nom, hors Internet ?
- comment réagissent les téléphones des clients : Android modestes, iPhone, DNS privé, portail captif ?

Ces réponses ne s'obtiennent que **sur place**, avec le matériel réel. Cette étape livre donc un **kit d'essai**, et **aucun code de synchronisation**.

## 2. Règles

- **R191** — Aucun code de synchronisation Edge ↔ Cloud n'est écrit avant que les résultats du prototype soient consignés (§5) et qu'une stratégie soit **retenue**. Cela couvre : file d'envoi, accusés de réception, conflits, numérotation par nœud, nœuds Edge. Le mode Edge n'est promis à aucun établissement avant cette décision (§25.9).
- **R192** — Trois stratégies d'accès sont comparées (§3). Toutes utilisent **la même image** que le Cloud, en `APP_NODE_ROLE=edge` (docs/01 §1).
- **R193** — Le serveur local n'est **jamais exposé sur Internet** (§12.5) : aucune redirection de port sur la box, et l'accès d'administration passe par le réseau local.
- **R194** — La page de diagnostic (`/diagnostic-reseau`) :
  - ne lit **aucune donnée métier** et n'envoie rien au serveur en dehors de ses propres contrôles techniques ;
  - affiche un rapport que le testeur copie dans la feuille de résultats.
- **R195** — Le prototype tourne sur une **base de test** : aucune donnée réelle (§23.2). L'établissement, les tables et les QR Codes d'essai sont créés sur le serveur local lui-même.
- **R196** — La décision finale est **go** ou **no-go** sur des critères écrits à l'avance (§4.3). Un « no-go » est un résultat valable : l'établissement reste alors sur le niveau A (PWA, docs/12) et le mode secours papier (§25.15).

## 3. Stratégies à comparer

| | A — Nom public, DNS local (« split-horizon ») | B — Nom local, autorité de certification interne | C — HTTP sur le réseau local |
|---|---|---|---|
| Adresse du QR | `https://commande.<domaine>/q/…` | `https://sgdc.lan/q/…` | `http://sgdc.lan/q/…` |
| Résolution | Sur le Wi-Fi du lieu, la box résout ce nom vers le serveur local ; ailleurs (4G), le DNS public le résout vers le Cloud | DNS de la box | DNS de la box |
| Certificat | Public, valide partout, obtenu par défi DNS (Let's Encrypt DNS-01) **sans ouvrir de port** | Émis par l'autorité interne de Caddy : **refusé par les téléphones des clients** tant qu'elle n'y est pas installée | Aucun |
| Service worker, PWA, caméra | Oui | Seulement sur les appareils du personnel où l'autorité est installée | **Non** : le navigateur n'autorise pas ces fonctions hors HTTPS |
| Prérequis | Domaine (D3) chez un DNS doté d'une API (Cloudflare par défaut) ; box capable de DNS local | Box capable de DNS local | Box capable de DNS local |
| Pressenti pour | **Clients et personnel** | Personnel seulement, en secours | Comparaison seulement |

Points d'attention à mesurer, pour A surtout :
- le **DNS privé** d'Android (« DNS over TLS ») ou un DNS forcé (8.8.8.8) **contourne** la box : le téléphone part vers le Cloud, injoignable pendant la coupure ;
- le **cache DNS** du téléphone, juste après la coupure ou le retour d'Internet ;
- un **portail captif** peut afficher la page de bienvenue et guider vers le menu.

## 4. Protocole d'essai

### 4.1 Matériel

- Un **mini-PC** sous Linux (Ubuntu Server LTS), 4 Go de RAM au moins, SSD, avec Docker et Docker Compose. **IP fixe réservée** dans la box (bail DHCP statique).
- Une **box ou un routeur Wi-Fi** permettant d'ajouter une entrée DNS locale : beaucoup de box opérateur ne le permettent pas. Un routeur sous OpenWrt, ou un serveur DNS local sur le mini-PC annoncé par la box, convient.
- Des téléphones variés : au moins **3 Android** (dont un modeste et un avec le DNS privé activé), **1 iPhone**, et la **tablette** des écrans cuisine et salle.
- Pour la stratégie A : le domaine (D3) et un jeton d'API DNS limité à la zone (secret, jamais dans le dépôt).

### 4.2 Mise en place

1. Sur le mini-PC : cloner le dépôt, copier `.env.edge.example` en `.env`, renseigner les secrets et choisir la stratégie (`EDGE_TLS=dns`, `internal` ou `http`).
2. Démarrer `docker compose -f compose.edge.yaml up -d --build`, puis `docker compose -f compose.edge.yaml run --rm app php artisan migrate --force`.
3. Dans la box : entrée DNS locale `EDGE_HOST` → IP du mini-PC. **Aucune redirection de port.**
4. Sur un téléphone connecté au Wi-Fi : ouvrir `https://EDGE_HOST/diagnostic-reseau`. Le rôle affiché doit être **edge**.
5. Dans l'espace pro du serveur local : créer l'établissement d'essai, une zone, deux tables, des produits, puis imprimer les QR Codes.

### 4.3 Scénarios et critères (go si tous sont remplis avec la stratégie retenue)

| # | Scénario | Critère de réussite |
|---|---|---|
| P1 | Internet présent, téléphone sur le Wi-Fi, scan du QR | Le menu s'ouvre en moins de 3 s, sans alerte de certificat ; le diagnostic indique « edge » |
| P2 | **Internet coupé** (câble de la box débranché), scan du QR | Idem P1 : menu, commande, suivi |
| P3 | Internet coupé : commande passée | Visible en moins de 2 s sur l'écran cuisine (tablette) ; diagnostic « temps réel : OK » |
| P4 | Internet coupé : retour d'Internet | Rien ne casse côté client et personnel ; le diagnostic reste « edge » sur le Wi-Fi |
| P5 | Téléphone en **4G** (hors Wi-Fi), scan du même QR | Stratégie A : ouvre le **Cloud** (rôle « cloud ») ; le comportement est noté pour les autres stratégies |
| P6 | Android avec **DNS privé** activé | Comportement noté. Si le Cloud est injoignable pendant la coupure, il faut une consigne au client ou un portail captif |
| P7 | Service worker et installation (niveau A sur l'Edge) | « Service worker : OK » dans le diagnostic ; ouverture hors réseau après installation |
| P8 | Redémarrage du mini-PC | Service rétabli seul en moins de 2 min, sans intervention |
| P9 | Changement de bail DHCP du mini-PC | Pris en compte, grâce à l'IP réservée |
| P10 | 15 téléphones simultanés, 30 commandes en 5 minutes | Aucune erreur ; latence médiane du diagnostic sous 200 ms |

## 5. Résultats (à remplir sur place)

| Date | Lieu | Box / routeur | Stratégie | Scénario | Appareil | Résultat | Rapport du diagnostic |
|---|---|---|---|---|---|---|---|
| | | | | | | | |

**Décision** : *(go ou no-go, stratégie retenue, réserves)*. Elle conditionne la suite de la Phase 10 :
- nœuds Edge (`edge_nodes`) et image en rôle `edge` ;
- file d'envoi des `sync_events` avec accusés de réception ;
- journal et revue des conflits, en particulier financiers ;
- numérotation des commandes par nœud ;
- sauvegardes locales.

## 6. Ce que contient le kit

| Élément | Rôle |
|---|---|
| `compose.edge.yaml` | Pile complète sur le mini-PC (application, worker, ordonnanceur, temps réel, PostgreSQL, Redis, Caddy), même image que le Cloud, `APP_NODE_ROLE=edge` |
| `.env.edge.example` | Variables du serveur local, sans secret |
| `docker/caddy/edge/*.Caddyfile` | Les trois stratégies d'accès : `dns` (A), `internal` (B), `http` (C). Elles partagent les règles de l'application (`docker/caddy/app.caddy`, aussi utilisées par le Cloud) |
| Image `web-edge` (Dockerfile) | Caddy avec le module DNS, pour la stratégie A (Cloudflare par défaut, modifiable à la construction) |
| `/diagnostic-reseau` | Page à ouvrir sur chaque téléphone ; elle produit le rapport de la colonne « Rapport » |

La CI construit l'image `web-edge`, valide chaque Caddyfile avec Caddy lui-même et contrôle `compose.edge.yaml`. Rien n'a encore tourné sur du matériel réel : c'est l'objet de l'essai.
