# 15 — Données personnelles : conservation et anonymisation

*Décision D7 du 30/11/2026 ([02-blocages-et-risques.md](02-blocages-et-risques.md)) ; cahier §17 : « politique de conservation des données », « suppression/anonymisation selon les obligations applicables », « données client minimales ».*

## 1. Inventaire des données personnelles des clients

Les clients n'ont pas de compte. Leurs données personnelles se limitent à ce qu'ils saisissent :

| Donnée | Table | Module |
|---|---|---|
| Nom, téléphone, remarque sur la commande | `orders.customer_name`, `customer_phone`, `customer_note` | Ordering |
| Remarque sur un article (« sans piment… », texte libre) | `order_items.note` | Ordering |
| Messages du chat | `messages.body` | Messaging |
| Remarque d'une demande (appel, addition) | `service_requests.note` | FloorManagement |
| Nom du payeur, saisi par le caissier | `payments.payer_label` | Billing |
| Session du téléphone (jeton haché, table, horaires) | `customer_sessions` | QrAccess |

Ne contiennent **aucune** donnée personnelle de client :
- les journaux d'événements (`sync_events`) et d'audit ;
- les notifications ;
- les exports CSV (R171) ;
- les clés d'idempotence (empreinte seulement).

Les données du **personnel** (comptes, journaux d'audit) ne relèvent pas de cette politique.

## 2. Règles

- **R185** — **90 jours** après la fin d'une commande, ses données personnelles sont **anonymisées**. La fin est la clôture, la livraison ou l'annulation ; à défaut, la réception, pour une commande restée en suspens. Concrètement :
  - nom, téléphone et remarques de la commande et de ses articles passent à vide ;
  - les messages du chat d'une conversation sans activité depuis 90 jours sont supprimés (la conversation reste, vide) ;
  - les remarques des demandes de plus de 90 jours passent à vide ;
  - le nom du payeur des paiements de plus de 90 jours passe à vide.
- **R186** — Les **pièces financières** restent intactes pendant **10 ans**, sans donnée personnelle : commandes, lignes, additions, paiements, remboursements, caisse. Les montants, taxes, numéros et dates ne changent jamais : les rapports et la comptabilité restent justes. La suppression au-delà de 10 ans n'est pas construite : la première échéance tombe en 2036.
- **R187** — Les **sessions client** terminées ou expirées depuis plus de **30 jours** sont supprimées. Les commandes et demandes qui y étaient rattachées perdent ce lien (clé étrangère `ON DELETE SET NULL`), rien d'autre.
- **R188** — La tâche `sgdc:data:retention` tourne **chaque jour** à 03:30 UTC. Chaque module efface ses propres données, via le contrat `App\Support\Privacy\RetentionTask` : aucune table n'est touchée par un autre module. La tâche est **idempotente** : une deuxième exécution ne trouve plus rien. Les modèles « en ajout seul » (messages) sont contournés uniquement par cette tâche, de façon explicite.
- **R189** — Chaque exécution est **journalisée** (`retention_runs` : statut, nombre d'enregistrements traités par catégorie, sans aucune valeur effacée). Un échec est une alerte critique (R179). L'état de santé (R178) signale une tâche qui n'a pas réussi depuis plus de 26 heures.
- **R190** — `sgdc:data:retention --dry-run` compte ce qui serait traité **sans rien modifier**, pour contrôle avant la première exécution réelle.

Durées réglables par configuration (`DATA_RETENTION_CUSTOMER_DAYS`, `DATA_RETENTION_SESSION_DAYS`), avec un **minimum** de 7 jours : une erreur de saisie ne peut pas tout effacer d'un coup.

## 3. Limites et points à confirmer

- Les durées doivent être **confirmées** au regard du droit togolais de la protection des données (et de celui de chaque pays de déploiement) avant le pilote.
- Les **sauvegardes** gardent les données telles qu'elles étaient au moment de la sauvegarde, pendant leur rétention (14 jours, R174). Une donnée anonymisée disparaît donc entièrement des sauvegardes au plus tard 14 jours après.
- **Demande d'effacement** d'un client avant l'échéance : pas encore d'écran dédié. Le client n'ayant pas de compte, il faut l'identifier par le numéro de commande et le téléphone ; la procédure manuelle sera écrite avec l'établissement pilote.
- Les remarques de **service** saisies par le personnel (signalements, motifs) peuvent citer un client. Elles ne sont pas effacées : la consigne à donner au personnel est de ne pas y écrire de nom.
