# Guide de l'administrateur de la plateforme

*Pour la personne qui installe, met à jour et surveille le serveur. Il n'existe pas encore d'interface d'administration de la plateforme : l'administration se fait en ligne de commande, sur le serveur, avec Docker Compose.*

## 1. Où trouver quoi

| Besoin | Document |
|---|---|
| Installation locale, commandes de vérification | `README.md` |
| Variables d'environnement | [04-variables-et-services.md](../04-variables-et-services.md) |
| Architecture | [01-architecture.md](../01-architecture.md) |
| Modèle de données | [19-modele-de-donnees.md](../19-modele-de-donnees.md) |
| API | [api/openapi.json](../api/openapi.json) |
| Rôles et permissions | [05-roles-permissions.md](../05-roles-permissions.md) |
| Déploiement, sauvegarde, restauration, supervision | [14-preproduction.md](../14-preproduction.md) |
| Données personnelles | [15-donnees-personnelles.md](../15-donnees-personnelles.md) |
| Mode hors ligne et limites | [12-pwa-reseau.md](../12-pwa-reseau.md), [16-edge-prototype-reseau.md](../16-edge-prototype-reseau.md) |
| Sécurité | [17-revue-securite.md](../17-revue-securite.md) |
| Tests de charge | [18-tests-de-charge.md](../18-tests-de-charge.md) |

## 2. Commandes courantes

Toutes s'exécutent dans le conteneur de l'application : `docker compose run --rm app php artisan <commande>`.

| Commande | Rôle |
|---|---|
| `sgdc:preflight` | Contrôle de la configuration (aussi exécuté au démarrage, en production) |
| `migrate --force` | Applique les migrations. **Jamais automatique** : à lancer après chaque mise à jour |
| `sgdc:health` | État des composants : base, cache, files, temps réel, disque, ordonnanceur, sauvegardes, conservation des données |
| `sgdc:backup:run` / `:verify` / `:list` / `:fetch` | Sauvegarde, restauration de contrôle, liste, récupération déchiffrée |
| `sgdc:data:retention [--dry-run]` | Conservation des données personnelles : simulation, puis application |
| `down` / `up` | Maintenance : l'application affiche une page d'attente |

Tâches automatiques (conteneur `scheduler`), heures en UTC :
- battement de l'ordonnanceur et signalement des retards : chaque minute ;
- santé : toutes les 5 minutes ;
- sauvegarde : chaque jour à 02:30 ;
- conservation des données : chaque jour à 03:30 ;
- restauration de contrôle : le dimanche à 04:00.

## 3. Mettre à jour l'application

1. Prévenir les établissements si une maintenance est nécessaire (hors service, de préférence).
2. `git pull` de la version voulue. Seulement une version dont la **CI est au vert**.
3. `docker compose build`, puis `docker compose run --rm app php artisan sgdc:backup:run` : une sauvegarde **avant** la mise à jour.
4. `docker compose up -d`, puis `docker compose run --rm app php artisan migrate --force`.
5. `sgdc:health`, puis un parcours de contrôle : connexion, menu public, commande sur un QR de test.

## 4. Surveiller

- La supervision externe appelle `GET /api/v1/system/health` avec le jeton `HEALTH_CHECK_TOKEN`, et alerte si la réponse n'est pas 200.
- Les alertes critiques partent vers `LOG_ALERT_WEBHOOK_URL` : sauvegarde ou restauration de contrôle en échec, état dégradé, conservation des données en échec.
- Journaux : `docker compose logs -f app queue scheduler reverb web`.

## 5. Incidents

| Symptôme | Premier geste |
|---|---|
| `sgdc:health` : **ordonnanceur** en échec | `docker compose ps` ; redémarrer le conteneur `scheduler` |
| **Files** : tâche en attente ou en échec | Redémarrer `queue` ; lire l'erreur dans `failed_jobs` (`php artisan queue:failed`) |
| **Temps réel** injoignable | Redémarrer `reverb`. Les écrans passent d'eux-mêmes en actualisation périodique et l'annoncent |
| **Sauvegarde** trop ancienne ou en échec | Lire l'erreur (`sgdc:backup:list`, journaux), corriger, relancer `sgdc:backup:run` puis `:verify` |
| **Disque** presque plein | Vérifier la rétention des sauvegardes locales et la taille des journaux ; agrandir le disque |
| Perte de la base | Procédure de **restauration réelle**, [14-preproduction.md](../14-preproduction.md) §4.3 |

## 6. Règles à ne jamais enfreindre

- Ne jamais copier de données réelles dans un environnement de test sans anonymisation (§23.2).
- Ne jamais déposer de secret dans le dépôt Git : tout passe par `.env`, sur le serveur.
- Conserver `BACKUP_ENCRYPTION_KEY` et `APP_KEY` **hors du serveur** (coffre du propriétaire). Sans la première, aucune sauvegarde n'est récupérable ; sans la seconde, les QR Codes ne peuvent plus être réimprimés.
- Ne jamais lancer le test de charge (`tests/load/rush.mjs`) contre la production.
