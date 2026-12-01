# 18 — Tests de charge : scénario « coup de feu » et première mesure

*Cahier §18 (performance et disponibilité), §22 Phase 11 (« tests de charge »), §25.5 (affluence). Le cahier demande de n'annoncer **aucun** objectif de temps de réponse avant des tests sur le serveur réel : les chiffres ci-dessous ne valent que pour ce qu'ils mesurent.*

## 1. Le scénario

`tests/load/rush.mjs` (Node, sans dépendance) passe uniquement par l'API réelle, comme un téléphone et un écran du personnel :

1. **Mise en place**, sur une base **dédiée** :
   - un gérant s'inscrit, crée un établissement (Togo, XOF), une taxe, un poste et un produit ;
   - il crée 20 tables avec leurs QR Codes, puis ouvre les commandes.
2. **Coup de feu** : N clients en même temps, **depuis la même adresse IP**, comme sur le Wi-Fi d'un établissement. Chacun :
   - scanne le QR (session client) ;
   - ouvre le menu ;
   - fait calculer son panier ;
   - commande, avec une clé d'idempotence ;
   - suit sa commande trois fois.

   Pendant ce temps, le tableau des commandes du personnel se recharge toutes les 2 s.
3. **Mesures** par étape : nombre de requêtes, médiane, 95ᵉ centile, maximum, statuts HTTP. Les parcours incomplets sont listés à part, et un rapport JSON est produit en option.

```
node tests/load/rush.mjs https://staging.<domaine> 60 rapport.json
```

Ne jamais le lancer contre la production : il crée un établissement et des commandes.

## 2. Défauts trouvés et corrigés

La première exécution a refusé **20 commandes sur 30** (HTTP 429) : chaque client n'en passait qu'une.

| # | Défaut | Correction |
|---|---|---|
| C1 | **Limite des envois de commande** : la clé « par téléphone » était lue dans un attribut posé par le middleware de session client. Or Laravel exécute la limitation **avant** ce middleware. Tout l'établissement partageait donc la clé `none`, soit **10 commandes par minute au total**. Le défaut existait depuis la Phase 4 ; les tests, qui n'utilisaient qu'un client, ne pouvaient pas le voir | Clé calculée à partir du cookie de session client lui-même (comme pour les demandes) |
| C2 | **Limite générale de l'API** : 120 requêtes par minute **par adresse IP** pour tout visiteur non connecté. Sur le Wi-Fi d'un lieu, tous les téléphones partagent cette adresse : une vingtaine de clients actifs suffisaient à l'atteindre | Limite **par téléphone** (cookie de session client). Plafond par adresse = limite × `RATE_LIMIT_SHARED_IP_FACTOR` (10 par défaut), en garde-fou contre l'abus |
| C3 | Plafonds par adresse des commandes (× 3), des demandes (× 3) et du chat (20 par minute) : trop bas pour un lieu entier | Même facteur partagé (× 10) |

Tests : `tests/Feature/Api/SharedIpRateLimitTest.php`. Il vérifie que :
- plusieurs téléphones d'un même Wi-Fi ne se bloquent pas les uns les autres ;
- un téléphone trop insistant, un visiteur anonyme et l'adresse entière restent limités ;
- les commandes sont comptées par téléphone.

## 3. Première mesure, locale et **indicative**

Conditions :
- poste de développement Windows ;
- serveur PHP intégré, qui traite **une requête à la fois**, sans opcache et sans cache de configuration ;
- PostgreSQL local, temps réel désactivé.

Ce montage met toutes les requêtes en file. Il donne une **borne basse**, pas une performance de production.

| Clients simultanés | Parcours complets | Erreurs | Envoi de commande (médiane / 95ᵉ centile) | Débit |
|---|---|---|---|---|
| 30 (avant correction) | 10 / 30 | 20 × 429 | — | — |
| 30 | **30 / 30** | 0 | 6,7 s / 7,1 s | ≈ 6 requêtes/s |
| 60 | **60 / 60** | 0 | 12,9 s / 14,7 s | ≈ 5,6 requêtes/s |

Lecture :
- **Fiabilité** : aucune perte ni aucun doublon, même avec un serveur saturé. Vérifié en base : 10, 30 et 60 commandes enregistrées pour 10, 30 et 60 envois acceptés, avec autant de clés d'idempotence distinctes.
- **Coût d'une requête** : environ 180 ms de traitement par requête dans ce montage (430 requêtes en 76 s, l'une après l'autre). Les durées affichées sont surtout du **temps d'attente**.
- **Charge en production** : le serveur réel (PHP-FPM, plusieurs processus, opcache, Redis) traitera les requêtes **en parallèle**.

## 4. Mesure qui fera foi (à faire sur le serveur de staging)

1. Déployer le staging (docs/14 §4.1) sur le VPS retenu (D3).
2. Lancer le scénario à 30, 60 puis 100 clients, depuis **un seul** poste : c'est la situation d'un Wi-Fi partagé.
3. Pendant le test, ouvrir un écran cuisine et un tableau des commandes dans un navigateur. Vérifier que les commandes y arrivent **en direct**, sans rechargement (§18).
4. Consigner les résultats ici, puis seulement fixer des objectifs, que le cahier demande de vérifier en conditions réelles. Les cibles pressenties sont :
   - envoi de commande : 95ᵉ centile sous 1 s à 60 clients ;
   - aucune erreur.
5. Ajuster si nécessaire :
   - le nombre de processus PHP-FPM ;
   - les limites (`RATE_LIMIT_*`, `RATE_LIMIT_SHARED_IP_FACTOR`) ;
   - la taille du VPS.
