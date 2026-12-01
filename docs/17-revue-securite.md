# 17 — Revue de sécurité interne (avant le pilote)

*Cahier §17, §22 Phase 11 (« audit sécurité »). Cette revue est **interne**, faite sur le code : elle ne remplace pas l'audit externe prévu en Phase 11, ni un test d'intrusion sur le serveur réel.*

## 1. Méthode

1. **Contrôle systématique des autorisations** : chaque route d'établissement (114) est appelée par un membre dont le rôle n'a **aucune permission**. Chacune doit répondre **403**, **avant** toute lecture de ressource ou validation de saisie. Test : `tests/Feature/Security/AuthorizationCoverageTest.php`. Il complète `IsolationTest`, qui couvre l'accès entre établissements (404).
2. **Recherche ciblée** des points sensibles :
   - injection HTML (`v-html`, `innerHTML`, `eval`) ;
   - requêtes SQL brutes ;
   - CORS ;
   - redirection après connexion ;
   - jetons (QR, suivi, invitations) ;
   - téléversement d'images ;
   - cookies et sessions ;
   - en-têtes ;
   - exports ;
   - journaux.
3. **Dépendances** : `composer audit` et `npm audit` exécutés en CI (R183).
4. **Rappel** des contrôles déjà en place : docs/14 §5.

## 2. Constats et corrections

| # | Constat | Gravité | État |
|---|---|---|---|
| S1 | `PATCH /settings` avec un corps vide, par un membre **sans permission** : réponse 200 avec tous les réglages, et une fausse entrée « réglages modifiés » au journal d'audit | **Moyenne** : lecture non autorisée et pollution du journal | **Corrigé** : `establishment.view` vérifiée d'abord ; une demande vide est refusée (`settings_empty`, 422) |
| S2 | Indicateur de connexion et service worker : leur réponse pouvait ramener l'ancien cookie de session pendant une connexion ou une inscription. L'utilisateur était alors déconnecté aussitôt | **Moyenne** : disponibilité, défaut intermittent | **Corrigé** : `system/status` et `system/health` sans session ; coquille du service worker demandée sans cookie (docs/12 §4) |
| S3 | Image de 5 Mo mais de dimensions immenses : le décodage peut saturer la mémoire du serveur (« bombe de décompression ») | **Moyenne** : déni de service | **Corrigé** : 5000 × 5000 pixels au plus (R62) |
| S4 | Trois routes validaient la saisie **avant** de vérifier la permission : 422 au lieu de 403 (modification de l'établissement, statut d'une table, disponibilité d'un produit) | Faible : seules les règles de validation étaient révélées | **Corrigé** : permission d'abord |
| S5 | Écrans de poste (KDS) : un identifiant de poste ou de ticket inconnu répondait 404 avant le contrôle de permission | Faible | **Corrigé** : contrôle grossier (`kds.operate` ou `kds.all_stations`) avant la recherche |
| S6 | Redirection après connexion : `//domaine` était accepté comme chemin interne. Le routeur l'ajoutait sous `/pro/`, donc sans sortie possible du site | Très faible | **Durci** : `//` et `/\` refusés |

Points vérifiés **sans défaut** :
- aucun `v-html`, `innerHTML` ni `eval` dans les interfaces ;
- requêtes SQL paramétrées ; les rares expressions brutes sont littérales ;
- pas de CORS : même origine seulement ;
- jetons de suivi, de session client et d'invitation aléatoires, stockés uniquement sous forme d'empreinte (SHA-256) et retrouvés par cette empreinte : une fuite de la base ne livre aucun de ces jetons. Les jetons de QR sont aussi retrouvés par empreinte, mais conservés **chiffrés** avec `APP_KEY` pour pouvoir réimprimer un QR (R32) : la clé de l'application doit donc rester secrète, et sa rotation implique de régénérer les QR ;
- images ré-encodées en WebP, ce qui supprime métadonnées et contenus cachés ;
- routes `/storage` désactivées (docs/14) ;
- documentation de l'API limitée au local ;
- exports protégés (R171) ;
- journaux sans donnée personnelle (docs/15).

## 3. Risques résiduels, pour l'audit externe

- **Pas de test d'intrusion** sur le serveur réel : en-têtes servis par Caddy, TLS, ports ouverts, configuration du VPS. À faire au premier déploiement (D3).
- **Mot de passe oublié** : pas de réinitialisation en libre-service. Le propriétaire réinvite le membre ; à revoir avec l'usage.
- **Double authentification** pour le propriétaire : non disponible. Recommandée avant d'ouvrir plusieurs établissements.
- **Limites de débit** par adresse IP : derrière un même Wi-Fi, tous les clients partagent une adresse. Les seuils sont à vérifier pendant le pilote, avec les tests de charge (docs/18).
- **Appareils partagés** (tablettes de cuisine) : les sessions restent ouvertes, ce qui est voulu pour le service. Leur protection repose sur le verrouillage de l'appareil et le réseau du lieu (§12.5).

## 4. Tests ajoutés

- `tests/Feature/Security/AuthorizationCoverageTest.php` :
  - 114 routes refusées à un membre sans permission ;
  - image trop grande refusée.
- `tests/Feature/Api/SystemStatusTest.php` : aucun cookie de session sur `system/status` et `system/health`.
- `tests/Feature/Pwa/PwaTest.php` : coquille mise en cache sans cookie.
