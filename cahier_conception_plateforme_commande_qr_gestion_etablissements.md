# Cahier de conception fonctionnelle et technique
# Plateforme intelligente de commande QR Code et de gestion des établissements

> **Document de référence pour Claude Code**  
> Version : 1.0 — 29 novembre 2026  
> Statut : conception produit et spécifications initiales  
> Langue de l'interface initiale : français, architecture prête pour l'anglais  
> Positionnement : SaaS multi-établissements, multi-sites, Cloud + fonctionnement local hors Internet

---

## 0. Instructions prioritaires pour Claude Code

Tu interviens comme **architecte logiciel senior, product engineer, UX/UI designer et développeur full-stack**. Ta mission est de transformer ce cahier de conception en une application exploitable, sécurisée, maintenable et testable.

### 0.1 Règles de travail impératives

1. **Commence par analyser le dépôt existant** : arborescence, technologies, conventions, dépendances, scripts, migrations, tests, variables d'environnement et état Git.
2. Si un projet existe déjà, conserve son architecture pertinente. Ne réécris pas tout et ne remplace pas arbitrairement des choix techniques fonctionnels.
3. Avant toute modification, établis un état initial et identifie les risques. Préserve les fichiers originaux et l'historique Git.
4. Ne supprime pas de données, migrations, fichiers, branches ou fonctionnalités sans justification et autorisation explicite.
5. Ne fais aucun `git push --force`, aucune réinitialisation destructive et aucun déploiement en production sans autorisation.
6. Ne place jamais de secrets, mots de passe, clés API ou données personnelles dans le dépôt. Prévois `.env.example` et une configuration documentée.
7. N'invente pas de fonctionnalités qui ne sont pas demandées. Les recommandations de ce document sont les décisions de conception à appliquer, sauf incompatibilité technique démontrée.
8. Ne simule jamais une fonctionnalité comme si elle était opérationnelle. Une intégration indisponible doit être clairement identifiée comme telle.
9. Toute fonctionnalité doit être reliée à ses permissions, ses règles métier, ses états, ses validations et ses tests.
10. Travaille par étapes livrables. À chaque étape, indique ce qui est terminé, ce qui reste, les fichiers importants modifiés et les tests exécutés.
11. Priorise la sécurité, la fiabilité des commandes, la cohérence financière et la continuité de service avant les animations ou les effets visuels.
12. N'expose jamais au client final les interfaces internes de gestion, les données d'autres établissements ou les informations sensibles des employés.

### 0.2 Première action attendue

Avant de coder, produire :
- un audit de l'environnement et du dépôt ;
- une proposition d'architecture adaptée à l'existant ;
- la liste des éventuels blocages techniques ;
- un plan d'implémentation découpé en phases ;
- une liste des variables et services externes nécessaires.

Ne commence pas par générer toutes les pages avec des données fictives. Construis d'abord les fondations métier, les modèles de données, les autorisations et les flux de commande.

---

# 1. Vision du produit

## 1.1 Problème à résoudre

Dans les restaurants, bars, lounges, boîtes de nuit et autres établissements disposant de tables ou d'assises numérotées, la prise de commande dépend souvent d'un serveur qui doit :

- se déplacer jusqu'à la table ;
- écouter et noter la commande ;
- transmettre celle-ci à la cuisine ou au bar ;
- revenir informer le client ;
- récupérer les articles préparés ;
- retrouver la bonne table ;
- gérer les demandes supplémentaires et l'addition.

Ce fonctionnement peut entraîner des temps d'attente, des oublis, des erreurs de saisie, des commandes perdues, une mauvaise coordination entre salle et cuisine, une difficulté à suivre les ventes et un manque de visibilité pour le gérant.

## 1.2 Solution proposée

Créer une plateforme permettant au client de scanner un QR Code associé à une table, une place ou une zone, de consulter le catalogue de l'établissement, de commander directement depuis son téléphone et de suivre l'évolution de sa commande.

Le personnel reçoit instantanément les commandes sur des écrans adaptés à ses postes (cuisine, bar, caisse, service). Le système conserve le rattachement de chaque commande à sa table et permet au personnel de livrer au bon endroit.

Le responsable dispose d'un tableau de bord centralisé pour superviser les opérations, les ventes, les produits, les employés, les stocks et les performances.

## 1.3 Promesse produit

**Le client commande. L'établissement reçoit. La bonne équipe prépare. Le bon serveur livre. Le gérant pilote.**

## 1.4 Principes fondamentaux

- Simplicité maximale pour le client : scanner, consulter, choisir, commander.
- Aucun compte obligatoire pour passer une commande standard.
- Rattachement fiable de chaque commande à une table ou une place.
- Transmission en temps réel vers le bon poste de préparation.
- Gestion explicite des statuts et des responsabilités.
- Historique complet et traçabilité des opérations.
- Interface adaptée aux téléphones, tablettes et ordinateurs.
- Mode dégradé et fonctionnement local en cas de perte d'Internet.
- Architecture multi-établissements sans fuite de données.
- Compatibilité avec les usages de terrain : connexion instable, appareils modestes, personnel peu formé au numérique.

---

# 2. Positionnement et modèle commercial

## 2.1 Nature du produit

SaaS B2B multi-tenant. Un compte professionnel peut gérer un ou plusieurs établissements, et chaque établissement peut contenir plusieurs espaces, salles, zones, tables et postes de préparation.

Exemples :
- Un restaurateur possède deux restaurants.
- Un groupe possède un restaurant, un lounge et une boîte de nuit.
- Un hôtel possède plusieurs points de restauration.
- Un établissement possède une terrasse, une salle VIP et une salle principale.

Les données de chaque organisation doivent être strictement isolées.

## 2.2 Modèle de revenus recommandé

Prévoir une offre SaaS par établissement, avec facturation mensuelle ou annuelle. La grille tarifaire ne doit pas être codée en dur : elle sera administrable.

Pistes de monétisation à valider commercialement :
- abonnement Starter : établissement unique, fonctions essentielles ;
- abonnement Pro : plusieurs postes, statistiques avancées, stocks et automatisations ;
- abonnement Business : multi-sites, rapports consolidés, rôles avancés et assistance prioritaire ;
- options : matériel, installation du serveur local, personnalisation de marque, SMS ou WhatsApp selon les coûts fournisseurs.

Ne pas prélever automatiquement une commission sur chaque commande dans le MVP. Le modèle principal est l'abonnement logiciel. Les frais de paiement éventuels doivent être transparents et configurables.

## 2.3 Cibles

| Segment | Besoin prioritaire |
|---|---|
| Restaurant | Commande à table, cuisine, addition |
| Bar / bar à bière | Commande rapide, bar, tables |
| Lounge / boîte de nuit | Tables réservées, bouteilles, extras, plusieurs commandes par table |
| Fast-food | Menu, préparation, retrait ou service à table |
| Hôtel | Plusieurs points de vente et service en salle |
| Café / glacier | Catalogue simple et service rapide |
| Événementiel | Tables numérotées, commandes ponctuelles, forte affluence |

---

# 3. Périmètre fonctionnel

## 3.1 Modules de la plateforme

1. Gestion des organisations et établissements.
2. Gestion des espaces, zones, tables et places.
3. Génération et gestion des QR Codes.
4. Menu numérique / catalogue de produits et services.
5. Panier et commande client.
6. Gestion des commandes et workflow.
7. Écrans de préparation cuisine / bar (KDS).
8. Gestion des serveurs et livraison.
9. Notifications en temps réel.
10. Chat client-personnel lié à une commande.
11. Gestion des paiements, additions et clôtures.
12. Caisse et opérations financières.
13. Gestion des produits, catégories, variantes et suppléments.
14. Gestion des stocks et recettes (niveau progressif).
15. Tableau de bord et rapports.
16. Gestion des utilisateurs, rôles et permissions.
17. Paramètres, horaires, taxes, frais et règles de service.
18. PWA et fonctionnement hors ligne/local.
19. Journal d'audit et sécurité.
20. Abonnements SaaS et administration de la plateforme.

## 3.2 Priorisation

### MVP indispensable
- Organisation et établissement.
- Espaces, tables et QR Codes.
- Menu numérique.
- Panier et validation de commande.
- Attribution automatique de la table.
- Réception des commandes en temps réel.
- Écran de traitement cuisine/bar.
- Workflow de commande.
- Affectation et confirmation de livraison.
- Notifications dans l'application.
- Tableau de bord opérationnel.
- Gestion basique des utilisateurs et permissions.
- Historique des commandes.
- Paiement enregistré manuellement / paiement à la caisse.
- PWA installable.
- File locale et synchronisation de base, avec limites clairement documentées.

### Version 1.1
- Chat client-équipe.
- Demande d'addition et paiement à la caisse.
- Gestion des réservations et tables réservées.
- Rapports financiers avancés.
- Stocks et alertes de seuil.
- Impression des tickets.
- Notifications push si le navigateur et l'appareil les autorisent.

### Version 2
- Paiement en ligne et Mobile Money selon les fournisseurs disponibles.
- Mode Edge local complet avec synchronisation Cloud.
- Multi-sites consolidé.
- Gestion des recettes et déduction automatique des ingrédients.
- Programme de fidélité et promotions.
- Intégration comptable / export comptable.
- Intégrations POS et plateformes tierces.
- Prévisions de ventes et recommandations intelligentes.

Le MVP doit rester utilisable sans chat ni paiement en ligne. Ces éléments ne doivent pas retarder le cœur de la commande.

---

# 4. Parcours client — QR Code vers commande

## 4.1 Accès par QR Code

Chaque table ou place dispose d'un QR Code unique. Le QR Code contient un identifiant public opaque ou un jeton signé, jamais un identifiant de base de données séquentiel facile à deviner.

Exemple conceptuel :
`https://app.exemple.com/q/<token-public>`

Le serveur résout le jeton et retrouve :
- l'établissement ;
- l'espace / la zone ;
- la table ou la place ;
- les paramètres de service ;
- le menu actif ;
- la langue par défaut.

Le client n'a pas à sélectionner sa table manuellement.

### Règles de sécurité du QR Code
- Le jeton ne doit pas exposer les identifiants internes.
- Il doit être révocable et régénérable.
- Il doit pouvoir être désactivé lorsqu'une table est hors service.
- Une rotation du jeton ne doit pas casser les commandes déjà enregistrées.
- Prévoir un QR Code de test et un QR Code de production clairement distingués.
- Prévoir un mode de vérification visuelle : nom de l'établissement et numéro de table affichés avant la commande.
- Ne jamais accepter un simple numéro de table envoyé par le navigateur comme preuve d'appartenance à cette table.

## 4.2 Expérience client

1. Le client scanne le QR Code.
2. Une page légère s'ouvre sans installation obligatoire.
3. Le système affiche le nom de l'établissement, la zone et la table détectée.
4. Le client consulte le menu et les disponibilités.
5. Il choisit des articles, variantes, tailles, suppléments et quantités.
6. Il ajoute des remarques si l'établissement l'autorise.
7. Il consulte le panier, le prix et les éventuels frais.
8. Il confirme sa commande.
9. Le serveur enregistre la commande et retourne un numéro de référence.
10. Le client reçoit une confirmation et suit les statuts.
11. Il peut demander des informations ou appeler un serveur selon les fonctions activées.
12. Il reçoit une notification lorsque la commande est prête ou livrée.
13. Il peut demander l'addition ou clôturer son expérience selon le mode de paiement.

## 4.3 Commandes successives à une même table

Une table peut avoir plusieurs clients et plusieurs commandes. Il faut donc distinguer :
- la table ;
- la session de service de la table ;
- le visiteur / navigateur ;
- la commande ;
- l'addition / facture.

Chaque client peut commander individuellement sans écraser la commande d'un autre client.

Un établissement peut choisir entre :
- **addition par commande** : chaque commande peut être payée séparément ;
- **addition regroupée par table** : les commandes de la session sont regroupées ;
- **addition partagée** : le personnel répartit les montants entre plusieurs clients.

Ne pas fusionner automatiquement les commandes de personnes différentes.

## 4.4 Panier et confirmation

Le panier doit afficher :
- les articles ;
- les options et suppléments ;
- les quantités ;
- les remarques ;
- le prix unitaire ;
- les sous-totaux ;
- les taxes et frais applicables ;
- le total ;
- les éventuelles informations de délai, uniquement si elles sont fiables.

Au moment de confirmer, le serveur doit recalculer tous les prix et vérifier :
- que l'établissement accepte les commandes ;
- que la table est active ;
- que les produits sont disponibles ;
- que les options sélectionnées sont valides ;
- que les quantités sont autorisées ;
- que les prix sont ceux enregistrés côté serveur ;
- que les frais et taxes sont calculés selon les règles actives.

Le navigateur ne fait jamais autorité sur les prix.

## 4.5 Identification client

MVP : commande sans compte, avec session anonyme sécurisée. Le nom et le téléphone peuvent être facultatifs ou exigés par l'établissement.

Ne pas demander la création d'un compte pour commander. Prévoir une authentification facultative ultérieure pour fidélité et historique.

---

# 5. Gestion des tables, espaces et QR Codes

## 5.1 Hiérarchie

Organisation → Établissement → Espace / zone → Table ou place.

Exemples de zones :
- Salle principale
- Terrasse
- Bar
- VIP
- Rooftop
- Espace événementiel
- Salle privée

Chaque table comprend :
- nom ou numéro visible ;
- zone ;
- capacité ;
- type : table, comptoir, banquette, place, cabine, salon privé ;
- statut : disponible, occupée, réservée, à nettoyer, hors service ;
- QR Code associé ;
- éventuelles notes internes ;
- configuration de service.

## 5.2 Statuts de table

- Disponible
- Occupée
- Réservée
- En attente de nettoyage
- Hors service

La table peut passer à « occupée » dès la première commande acceptée, selon les paramètres. La fermeture de la session et la libération de la table doivent être une action explicite ou une règle configurable.

Une commande livrée ne signifie pas automatiquement que la table est libre.

## 5.3 Session de table

La session de table représente la période d'occupation et regroupe les commandes associées.

Elle contient :
- heure d'ouverture ;
- table ;
- nombre de convives facultatif ;
- commandes ;
- additions ;
- paiements ;
- serveur responsable facultatif ;
- heure de clôture ;
- statut.

Empêcher deux sessions ouvertes incompatibles sur une même table, sauf si l'établissement autorise explicitement le partage.

## 5.4 Gestion des QR Codes

Fonctions :
- générer un QR Code par table ;
- télécharger individuellement ou en lot ;
- imprimer une planche PDF ;
- afficher le nom de l'établissement et le numéro de table sur le support imprimé ;
- révoquer et régénérer ;
- marquer les QR Codes comme imprimés ;
- prévisualiser la destination ;
- tester le QR Code depuis le tableau de bord.

Prévoir une impression résistante et lisible, avec un lien court ou un QR Code de secours si possible.

---

# 6. Menu numérique et catalogue

## 6.1 Structure

Le catalogue est organisé par catégories, sous-catégories et produits.

Exemples :
- Entrées
- Plats
- Desserts
- Boissons
- Cocktails
- Bières
- Vins
- Bouteilles
- Menus / formules
- Extras

Chaque produit peut contenir :
- nom ;
- description ;
- image ;
- catégorie ;
- prix ;
- devise ;
- statut disponible / indisponible ;
- temps de préparation indicatif ;
- allergènes ;
- tags ;
- poste de préparation ;
- ordre d'affichage ;
- plages horaires de disponibilité ;
- taxes ;
- options ;
- suppléments ;
- quantité maximale par commande.

## 6.2 Variantes et suppléments

Exemples :
- Taille : petite, moyenne, grande.
- Cuisson : saignant, à point, bien cuit.
- Accompagnement : riz, frites, salade.
- Suppléments : fromage, sauce, topping.
- Boisson : format, parfum, marque.

Les groupes d'options doivent pouvoir définir :
- choix obligatoire ou facultatif ;
- sélection unique ou multiple ;
- minimum et maximum de choix ;
- supplément de prix ;
- disponibilité de chaque option.

## 6.3 Routage vers les postes

Un produit doit pouvoir être envoyé vers :
- cuisine ;
- bar ;
- pâtisserie ;
- caisse / retrait ;
- autre poste configurable.

Une commande contenant plusieurs produits peut générer plusieurs tickets de préparation, tout en conservant une seule commande client.

Exemple : un cocktail part au bar, un plat part en cuisine. Chaque poste traite ses lignes, et la commande globale progresse en fonction des lignes.

## 6.4 Disponibilité

Un produit peut être :
- disponible ;
- temporairement épuisé ;
- masqué ;
- programmé selon les horaires ;
- disponible uniquement dans certaines zones.

Le personnel doit pouvoir marquer rapidement un produit épuisé depuis l'interface de service.

---

# 7. Workflow de commande et traitement opérationnel

## 7.1 États de la commande

Cycle recommandé :

`DRAFT → SUBMITTED → ACCEPTED → IN_PREPARATION → READY → OUT_FOR_DELIVERY → DELIVERED → CLOSED`

États alternatifs :
- `REJECTED` : commande refusée avec motif ;
- `CANCELLED` : commande annulée selon les règles ;
- `ON_HOLD` : suspendue temporairement ;
- `PARTIALLY_READY` : certains articles sont prêts ;
- `PARTIALLY_DELIVERED` : certains articles sont livrés.

Le statut « payée / non payée » est indépendant du statut de préparation. Une commande peut être livrée et encore impayée, si le mode de paiement de l'établissement l'autorise.

## 7.2 Règles de transition

- Une commande soumise ne peut pas être modifiée librement sans conserver un historique.
- Une commande acceptée peut être envoyée en préparation.
- Chaque ligne de commande possède son propre statut.
- Une commande multi-postes peut être partiellement prête.
- La commande globale devient « prête » lorsque toutes les lignes concernées sont prêtes, ou selon une règle explicite de l'établissement.
- Une commande est « livrée » après confirmation par le serveur, pas simplement parce que la cuisine l'a marquée prête.
- La fermeture financière est distincte de la livraison.
- Toute annulation après acceptation doit demander un motif et conserver l'auteur et l'heure.
- Les transitions doivent être validées côté serveur et protégées par permissions.

## 7.3 Ordre de traitement

L'écran de réception doit présenter les commandes par priorité opérationnelle :
1. commandes en attente les plus anciennes ;
2. commandes urgentes explicitement signalées ;
3. commandes dont le délai cible est dépassé.

L'ordre chronologique doit être visible et stable. Ne pas modifier silencieusement la priorité. Une priorité manuelle doit être tracée avec l'utilisateur, l'heure et le motif.

Chaque commande affiche :
- numéro ;
- heure de réception ;
- temps écoulé ;
- table et zone ;
- nombre d'articles ;
- remarques ;
- statut ;
- niveau de priorité ;
- poste concerné ;
- serveur assigné si disponible.

## 7.4 Écran cuisine / bar (KDS)

Interface optimisée pour tablette ou écran tactile, lisible à distance.

Fonctions :
- nouvelles commandes en temps réel ;
- regroupement par poste ;
- colonnes par statut ;
- détail des articles et options ;
- notes client clairement visibles ;
- chronomètre ;
- bouton « commencer » ;
- bouton « prêt » ;
- traitement partiel des lignes ;
- alerte visuelle et sonore configurable ;
- filtre par zone, type et priorité ;
- historique récent ;
- mode plein écran.

L'écran doit se mettre à jour sans rechargement de page. En cas de déconnexion, afficher clairement l'état de connexion et les dernières données synchronisées.

## 7.5 Livraison par le serveur

Le personnel de salle voit les commandes prêtes à livrer.

Fonctions :
- liste des commandes prêtes ;
- table et zone en évidence ;
- affectation à un serveur ;
- confirmation de prise en charge ;
- confirmation de livraison ;
- signalement d'un article manquant ou d'une erreur ;
- historique des livraisons.

Le système ne doit jamais demander au serveur de deviner la table. La destination est héritée de la session de table et affichée clairement.

## 7.6 Gestion des retards

Un délai estimé peut être défini par catégorie ou produit, puis ajusté selon les capacités opérationnelles.

MVP : afficher le temps écoulé depuis la réception et des seuils de retard configurables.

Version ultérieure : estimation dynamique à partir de l'historique, de la charge des postes et du nombre de commandes en cours.

Ne jamais annoncer un délai précis au client sans données suffisamment fiables. Afficher plutôt « en préparation » ou « délai estimé : environ X minutes » avec une indication qu'il s'agit d'une estimation.

---

# 8. Notifications et communication

## 8.1 Notifications internes

Événements à notifier :
- nouvelle commande ;
- commande modifiée ;
- commande annulée ;
- nouvelle demande client ;
- commande prête ;
- commande en retard ;
- demande d'addition ;
- paiement enregistré ;
- rupture de stock.

Canaux :
- notifications dans l'application ;
- mise à jour temps réel ;
- signal sonore configurable ;
- notifications push lorsque disponibles ;
- SMS / WhatsApp en option ultérieure, selon les coûts et les règles de consentement.

Les notifications ne doivent pas être le seul mécanisme de réception. L'écran de commandes doit rester la source de vérité.

## 8.2 Notifications client

Le client doit recevoir :
- confirmation de réception ;
- confirmation de prise en charge si activée ;
- commande en préparation ;
- commande prête ;
- commande livrée ;
- réponse du personnel ;
- information importante sur un retard ou un article indisponible.

Le canal principal du MVP est la page de suivi ouverte sur son téléphone, mise à jour en temps réel lorsque la connexion le permet.

Prévoir un mécanisme de repli : actualisation périodique légère et conservation du numéro de commande. Les notifications push navigateur ne sont pas garanties sur tous les appareils.

## 8.3 Chat lié à une commande

Le chat permet au client de poser une question, par exemple :
- « Combien de temps reste-t-il ? »
- « Puis-je ajouter une boisson ? »
- « Il manque un article. »
- « Je souhaite parler à un serveur. »

Règles :
- conversation attachée à une commande et à une session client ;
- messages horodatés ;
- auteur clairement identifié ;
- notification au personnel ;
- indicateur lu / non lu ;
- historique conservé ;
- possibilité de clôturer la conversation ;
- limitation anti-spam et fréquence ;
- aucune divulgation des conversations d'autres tables.

Un message client ne modifie jamais automatiquement une commande. Une modification passe par une action métier validée et historisée.

---

# 9. Gestion financière, caisse et additions

## 9.1 Principes

Séparer strictement :
- commande ;
- facture / addition ;
- paiement ;
- mouvement de caisse ;
- remboursement ;
- remise ;
- taxe.

Ne jamais considérer qu'une commande est payée simplement parce que son statut est « livrée ».

## 9.2 Modes de paiement

Prévoir un système extensible :
- espèces ;
- carte bancaire ;
- Mobile Money ;
- paiement en ligne ;
- paiement externe ;
- paiement différé / compte autorisé.

Pour le MVP, l'employé peut enregistrer un paiement à la caisse avec :
- montant ;
- mode ;
- référence éventuelle ;
- utilisateur ayant encaissé ;
- date et heure.

Les paiements en ligne et Mobile Money ne seront activés qu'après choix et validation des fournisseurs, devises, frais, webhooks et obligations locales.

## 9.3 Paiements partiels et addition partagée

Prévoir la possibilité :
- de payer une commande en plusieurs fois ;
- de payer plusieurs commandes regroupées sur une table ;
- de répartir une addition entre plusieurs clients ;
- de laisser un solde restant.

La somme des paiements confirmés ne doit jamais dépasser le solde dû, sauf gestion explicite de pourboire ou de trop-perçu.

## 9.4 Caisse

Fonctions :
- ouverture de caisse ;
- fond initial ;
- encaissements ;
- dépenses autorisées ;
- remboursements ;
- clôture ;
- écart de caisse ;
- rapport par moyen de paiement ;
- journal des opérations.

Les corrections financières doivent être tracées. Pas de suppression définitive d'un paiement confirmé : utiliser annulation ou remboursement avec motif et audit.

## 9.5 Indicateurs financiers

- chiffre d'affaires brut ;
- remises ;
- taxes ;
- chiffre d'affaires net selon la définition retenue ;
- montant encaissé ;
- montant restant dû ;
- panier moyen ;
- ventes par période ;
- ventes par catégorie et produit ;
- ventes par établissement ;
- répartition des paiements ;
- annulations et remboursements ;
- écarts de caisse.

Définir précisément chaque indicateur et sa formule. Les rapports doivent distinguer les commandes créées, livrées, clôturées et encaissées.

---

# 10. Stocks et approvisionnement

## 10.1 MVP

Prévoir une disponibilité manuelle des produits. Un employé autorisé peut marquer un produit comme épuisé ou disponible.

## 10.2 Version évoluée

Gestion de :
- ingrédients ;
- unités ;
- recettes ;
- quantités consommées par produit vendu ;
- seuils d'alerte ;
- entrées et sorties ;
- pertes ;
- inventaires ;
- fournisseurs ;
- bons de réception.

La déduction automatique doit se faire sur un événement défini et non à chaque changement d'écran. Les annulations et remboursements doivent appliquer des règles de compensation explicites.

---

# 11. Tableau de bord et rôles

## 11.1 Dashboard gérant

Vue synthétique :
- commandes en attente ;
- commandes en préparation ;
- commandes prêtes ;
- commandes livrées ;
- tables occupées ;
- ventes du jour ;
- encaissements ;
- commandes en retard ;
- produits les plus vendus ;
- catégories les plus performantes ;
- activité par poste ;
- activité par serveur ;
- alertes de stock ;
- état de connexion Cloud / local.

Filtres : période, établissement, espace, poste, statut.

## 11.2 Gestion des utilisateurs

Rôles recommandés :
- **Propriétaire / Owner** : accès à l'organisation, abonnements, établissements et paramètres globaux.
- **Gérant / Manager** : supervision complète d'un ou plusieurs établissements.
- **Responsable de salle** : tables, serveurs, commandes et suivi de salle.
- **Serveur** : commandes assignées, demandes clients, livraison.
- **Cuisine** : commandes et lignes routées vers la cuisine.
- **Bar** : commandes et lignes routées vers le bar.
- **Caissier** : additions, encaissements et caisse.
- **Gestionnaire de stock** : produits, ingrédients et inventaires.
- **Auditeur / Lecture seule** : consultation autorisée sans modification.
- **Administrateur plateforme** : gestion du SaaS, assistance et supervision technique avec accès encadré.

Les permissions doivent être granulaires et configurables. Un utilisateur peut cumuler plusieurs rôles dans un établissement, sans obtenir automatiquement les droits sur les autres établissements.

## 11.3 Administration SaaS

Espace réservé à l'équipe éditrice :
- organisations ;
- établissements ;
- abonnements ;
- plans et options ;
- statut des comptes ;
- quotas ;
- usage ;
- assistance ;
- journaux techniques ;
- gestion des incidents ;
- activation de fonctionnalités ;
- suspension et réactivation contrôlées.

Les accès de support aux données des clients doivent être limités, justifiés et audités.

---

# 12. Mode hors ligne : architecture et limites réelles

## 12.1 Objectif

L'établissement doit continuer à prendre et traiter les commandes lorsqu'il perd sa connexion Internet, dans la mesure où le réseau local et le serveur local fonctionnent.

**Un mode hors ligne fiable nécessite un serveur Edge installé dans l'établissement** (mini-PC, ordinateur dédié ou matériel équivalent), connecté au réseau Wi-Fi local. Le QR Code doit ouvrir une adresse accessible sur ce réseau lorsque le Cloud est indisponible.

## 12.2 Trois niveaux de fonctionnement

### Niveau A — PWA avec cache
- menu déjà consulté pouvant rester visible ;
- interface pouvant s'ouvrir avec des ressources mises en cache ;
- panier temporaire conservé localement ;
- affichage d'un avertissement de connexion.

Limite : sans serveur accessible, une nouvelle commande ne peut pas être garantie comme reçue par l'établissement. Ne pas afficher une confirmation définitive si le serveur n'a pas accepté la commande.

### Niveau B — Réseau local avec serveur Edge
- téléphones clients connectés au Wi-Fi du lieu ;
- QR Code configuré pour accéder au service local ;
- serveur Edge accessible sur le LAN ;
- API et base locale ;
- écrans cuisine, bar et salle connectés au serveur local ;
- commandes reçues et traitées localement ;
- synchronisation avec le Cloud lorsque Internet revient.

C'est le mode hors ligne recommandé pour une promesse commerciale sérieuse.

### Niveau C — Cloud connecté
- service hébergé ;
- accès par Internet ;
- temps réel Cloud ;
- synchronisation des données ;
- supervision et rapports centralisés.

## 12.3 Réseau et QR Code en mode local

Un QR Code imprimé ne peut pas automatiquement basculer vers une adresse locale inconnue. Concevoir une stratégie explicite :

- le Wi-Fi de l'établissement est stable et accessible ;
- le QR Code peut utiliser un domaine local résolu par le réseau (DNS local) ;
- l'application détecte et explique le mode de connexion ;
- une page d'accueil Wi-Fi / portail captif peut guider le client ;
- les certificats HTTPS et les noms locaux doivent être conçus correctement ;
- une adresse IP locale codée en dur est déconseillée, car elle peut changer.

Faire un prototype technique avant de promettre le mode Edge à grande échelle.

## 12.4 Synchronisation

Prévoir une stratégie de synchronisation robuste :
- identifiants UUID générés localement ;
- événements horodatés ;
- identifiant d'origine (Cloud ou Edge) ;
- clé d'idempotence ;
- file d'événements à synchroniser ;
- accusé de réception Cloud ;
- reprise après interruption ;
- journal des conflits ;
- statut de synchronisation visible.

Ne pas synchroniser uniquement des états finaux. Utiliser des événements métier afin de pouvoir reconstruire l'historique.

### Règles de conflit

- Les commandes créées localement restent attribuées à leur établissement et à leur table.
- Les commandes ne sont jamais dupliquées grâce aux clés d'idempotence.
- Les paiements sont des opérations financières immuables ; tout conflit doit être mis en revue.
- Les modifications de prix et de menu doivent avoir une version.
- En cas de divergence, ne pas écraser silencieusement les données.
- Le serveur local reste la source opérationnelle pendant la coupure.
- Au retour d'Internet, synchroniser dans les deux sens selon des règles explicites.

## 12.5 Sécurité locale

- accès au réseau local protégé ;
- comptes employés authentifiés ;
- appareils administratifs autorisés ;
- chiffrement des communications lorsque possible ;
- sauvegardes locales ;
- mises à jour signées ou contrôlées ;
- procédure de récupération après panne du serveur Edge ;
- aucune exposition directe du serveur local sur Internet sans architecture sécurisée.

---

# 13. Architecture technique recommandée

## 13.1 Architecture générale

Recommander un **monolithe modulaire** pour le MVP, plutôt que des microservices prématurés. Il permet de livrer plus vite, de réduire les coûts et de garder une cohérence transactionnelle sur les commandes et paiements.

Architecture logique :
- application web responsive et PWA ;
- API métier ;
- base relationnelle ;
- moteur temps réel ;
- système de tâches asynchrones ;
- stockage média ;
- passerelle de synchronisation Edge/Cloud ;
- administration SaaS.

## 13.2 Stack cible

À adapter à l'audit initial du dépôt. Si aucun projet existant ne contraint le choix :

| Couche | Recommandation |
|---|---|
| Backend | Laravel, version stable supportée au démarrage |
| Langage backend | PHP version supportée par la version Laravel choisie |
| Frontend | Vue 3 + TypeScript |
| UI | Tailwind CSS + composants accessibles |
| Base de données | PostgreSQL |
| Cache / files | Redis |
| Temps réel | Laravel Reverb / WebSockets |
| Jobs | Laravel Queue |
| Authentification | Laravel Sanctum ou solution adaptée au contexte |
| PWA | Service Worker + Workbox ou équivalent maintenu |
| Stockage fichiers | stockage compatible S3 ou stockage local abstrait |
| Tests backend | PHPUnit ou Pest |
| Tests frontend | Vitest |
| Tests E2E | Playwright |
| Déploiement | Docker, VPS Linux |
| Supervision | logs structurés, monitoring et alertes |

Les versions exactes doivent être choisies au moment de l'implémentation en fonction du support officiel et de la compatibilité des dépendances.

## 13.3 Structure modulaire proposée

- Identity & Access
- Organizations & Tenancy
- Establishments
- Floor Management
- QR Access
- Catalog
- Pricing & Taxes
- Ordering
- Kitchen & Bar Operations
- Delivery
- Messaging & Notifications
- Billing & Payments
- Cash Register
- Inventory
- Analytics & Reporting
- Subscription Management
- Edge & Synchronization
- Audit & Security

Chaque module doit avoir des responsabilités claires et ne pas accéder directement aux tables d'un autre module sans contrat métier défini.

## 13.4 Multi-tenancy

Toutes les ressources métier doivent être rattachées à une organisation et/ou à un établissement.

Règles :
- filtrage tenant côté serveur ;
- vérification de l'appartenance à chaque requête ;
- politiques d'autorisation ;
- tests automatiques d'isolation ;
- aucun identifiant fourni par le client ne doit suffire à accéder à une ressource ;
- index adaptés sur `organization_id` et `establishment_id` ;
- journaux d'audit contextualisés.

Pour le MVP, base PostgreSQL partagée avec séparation logique stricte et tests systématiques. Évaluer des bases séparées uniquement si les besoins de clients importants le justifient.

---

# 14. Modèle de données initial

Le schéma suivant est conceptuel. Claude Code doit le normaliser et produire les migrations, contraintes, index et relations appropriés.

## 14.1 Identité et organisation

### `users`
- id UUID
- name
- email nullable
- phone nullable
- password_hash
- status
- last_login_at
- created_at
- updated_at

### `organizations`
- id UUID
- name
- slug
- owner_user_id
- status
- subscription_id nullable
- created_at
- updated_at

### `organization_members`
- id UUID
- organization_id
- user_id
- status

### `establishments`
- id UUID
- organization_id
- name
- slug
- type
- address
- timezone
- currency
- locale
- phone
- status
- order_acceptance_status
- settings JSONB
- created_at
- updated_at

### `establishment_members`
- id UUID
- establishment_id
- user_id
- status

### `roles`, `permissions`, `role_permissions`, `user_roles`
Tables de rôles et permissions, avec portée organisation ou établissement.

## 14.2 Espaces et tables

### `areas`
- id UUID
- establishment_id
- name
- description nullable
- sort_order
- status

### `service_tables`
- id UUID
- establishment_id
- area_id
- display_name
- table_type
- capacity
- status
- notes nullable

### `table_qr_tokens`
- id UUID
- table_id
- public_token_hash
- token_version
- status
- generated_at
- revoked_at nullable

### `table_sessions`
- id UUID
- establishment_id
- table_id
- opened_by nullable
- guest_count nullable
- status
- opened_at
- closed_at nullable

## 14.3 Catalogue

### `categories`
- id UUID
- establishment_id
- parent_id nullable
- name
- description
- image
- sort_order
- status

### `products`
- id UUID
- establishment_id
- category_id
- name
- description
- image
- sku nullable
- base_price
- currency
- availability_status
- preparation_time_minutes nullable
- preparation_station_id nullable
- tax_rule_id nullable
- sort_order
- available_from nullable
- available_until nullable
- created_at
- updated_at

### `product_option_groups`
- id UUID
- product_id
- name
- selection_type
- is_required
- min_selections
- max_selections

### `product_options`
- id UUID
- option_group_id
- name
- price_delta
- availability_status

### `preparation_stations`
- id UUID
- establishment_id
- name
- station_type
- status

## 14.4 Commandes

### `orders`
- id UUID
- establishment_id
- table_session_id
- table_id
- order_number
- public_tracking_token_hash
- source
- status
- priority
- subtotal
- discount_total
- tax_total
- fees_total
- total
- currency
- customer_name nullable
- customer_phone nullable
- customer_note nullable
- submitted_at
- accepted_at nullable
- completed_at nullable
- cancelled_at nullable
- created_at
- updated_at

### `order_items`
- id UUID
- order_id
- product_id nullable (conserver snapshot)
- product_name_snapshot
- quantity
- unit_price_snapshot
- options_snapshot JSONB
- note nullable
- line_total
- preparation_station_id nullable
- status
- created_at
- updated_at

### `order_status_history`
- id UUID
- order_id
- from_status nullable
- to_status
- changed_by nullable
- reason nullable
- created_at

### `preparation_tickets`
- id UUID
- order_id
- preparation_station_id
- status
- priority
- created_at
- started_at nullable
- ready_at nullable

### `delivery_assignments`
- id UUID
- order_id
- assigned_user_id
- assigned_by
- status
- assigned_at
- delivered_at nullable

## 14.5 Communication

### `customer_sessions`
- id UUID
- establishment_id
- table_session_id
- public_session_token_hash
- status
- expires_at

### `conversations`
- id UUID
- order_id
- customer_session_id
- status
- created_at
- closed_at nullable

### `messages`
- id UUID
- conversation_id
- sender_type
- sender_id nullable
- body
- read_at nullable
- created_at

### `notifications`
- id UUID
- establishment_id
- recipient_user_id nullable
- customer_session_id nullable
- type
- payload JSONB
- read_at nullable
- created_at

## 14.6 Finance

### `invoices`
- id UUID
- establishment_id
- table_session_id nullable
- order_id nullable
- invoice_number
- status
- subtotal
- tax_total
- discount_total
- total
- currency
- issued_at
- closed_at nullable

### `payments`
- id UUID
- invoice_id
- amount
- currency
- method
- status
- provider nullable
- provider_reference nullable
- received_by nullable
- paid_at nullable
- idempotency_key
- created_at

### `cash_sessions`
- id UUID
- establishment_id
- opened_by
- opening_amount
- closing_amount nullable
- expected_amount nullable
- status
- opened_at
- closed_at nullable

### `cash_movements`
- id UUID
- cash_session_id
- type
- amount
- reason
- reference_type nullable
- reference_id nullable
- created_by
- created_at

### `tax_rules`, `discounts`, `refunds`
Tables dédiées aux règles fiscales, remises et remboursements. Toute modification financière doit être historisée.

## 14.7 Stocks — phase ultérieure

- `ingredients`
- `units`
- `recipes`
- `recipe_items`
- `inventory_locations`
- `stock_movements`
- `stock_counts`
- `suppliers`
- `purchase_orders`

## 14.8 Synchronisation Edge

### `sync_events`
- id UUID
- organization_id
- establishment_id
- origin_node_id
- aggregate_type
- aggregate_id
- event_type
- payload JSONB
- occurred_at
- received_at nullable
- sync_status
- idempotency_key

### `edge_nodes`
- id UUID
- establishment_id
- node_name
- node_status
- last_seen_at
- software_version
- registered_at

## 14.9 Audit

### `audit_logs`
- id UUID
- organization_id
- establishment_id nullable
- actor_user_id nullable
- action
- entity_type
- entity_id
- before_snapshot JSONB nullable
- after_snapshot JSONB nullable
- ip_address nullable
- user_agent nullable
- created_at

Ne pas stocker inutilement de données sensibles dans les snapshots.

---

# 15. API et événements

## 15.1 Principes API

- API versionnée, par exemple `/api/v1`.
- Validation serveur systématique.
- Réponses d'erreur cohérentes.
- Pagination et filtres.
- Authentification des employés.
- Jetons publics limités pour les clients.
- Rate limiting.
- Idempotency keys sur les opérations sensibles.
- Contrats documentés via OpenAPI.
- Aucun prix ou statut critique accepté sans validation serveur.

## 15.2 Routes fonctionnelles indicatives

### Client
- `GET /public/qr/{token}`
- `GET /public/establishments/{slug}/catalog`
- `POST /public/orders`
- `GET /public/orders/{trackingToken}`
- `POST /public/orders/{trackingToken}/messages`
- `POST /public/table-sessions/{token}/assistance-request`

### Employé
- `GET /orders`
- `GET /orders/{id}`
- `POST /orders/{id}/accept`
- `POST /orders/{id}/start`
- `POST /orders/{id}/ready`
- `POST /orders/{id}/cancel`
- `POST /orders/{id}/assign-delivery`
- `POST /orders/{id}/confirm-delivery`

### Gestion
- CRUD établissements, espaces, tables, QR Codes, catégories, produits, options, postes et utilisateurs.
- Routes de caisse, paiements, rapports et paramètres avec permissions strictes.

Ces routes sont indicatives. Définir les contrôleurs et actions métier selon les conventions retenues.

## 15.3 Événements temps réel

Événements possibles :
- `OrderSubmitted`
- `OrderAccepted`
- `OrderStatusChanged`
- `OrderItemStatusChanged`
- `PreparationTicketCreated`
- `OrderReady`
- `DeliveryAssigned`
- `OrderDelivered`
- `CustomerMessageReceived`
- `PaymentRecorded`
- `ProductAvailabilityChanged`
- `TableSessionOpened`
- `TableSessionClosed`

Les canaux WebSocket doivent être privés ou autorisés. Le client ne doit écouter que les événements de sa commande ou de sa session. Un employé ne doit écouter que les établissements et postes autorisés.

---

# 16. UX/UI et direction artistique

## 16.1 Principes de design

- Design moderne, professionnel et rassurant.
- Mobile-first pour le client.
- Tablette-first pour cuisine, bar et salle.
- Desktop-first pour la gestion et les rapports.
- Navigation simple, hiérarchie visuelle forte.
- Contraste suffisant et typographie lisible.
- Actions importantes accessibles en un ou deux gestes.
- Feedback immédiat lors d'une action.
- États vides utiles et explicatifs.
- Chargements et erreurs clairement présentés.
- Pas d'animations lourdes dans les écrans opérationnels.

L'interface doit pouvoir être personnalisée par établissement : logo, couleurs, image de couverture, coordonnées, langue et présentation du menu.

## 16.2 Interface client

Écrans :
1. Identification établissement/table.
2. Menu / catégories.
3. Recherche et filtres.
4. Détail produit.
5. Options et suppléments.
6. Panier.
7. Confirmation.
8. Suivi de commande.
9. Conversation / assistance.
10. Demande d'addition ou d'aide.

La commande doit rester possible sans créer de compte. Le menu doit être rapide à charger même avec une connexion faible.

## 16.3 Interface opérationnelle

Écrans :
- tableau de commandes ;
- cuisine ;
- bar ;
- salle et plan des tables ;
- livraison ;
- caisse ;
- chat / demandes clients.

Les commandes nouvelles doivent être immédiatement visibles, mais l'interface ne doit pas devenir chaotique en période d'affluence. Prévoir filtres, regroupement, sons configurables et indicateurs de retard.

## 16.4 Dashboard de gestion

Navigation :
- Vue d'ensemble
- Commandes
- Plan de salle
- Menu & produits
- Postes de préparation
- Utilisateurs & équipe
- Caisse & paiements
- Stocks (si activé)
- Rapports
- Paramètres

Prévoir une interface responsive, mais ne pas sacrifier la densité d'information sur les écrans de gestion.

---

# 17. Sécurité, confidentialité et fiabilité

Exigences minimales :
- mots de passe hachés avec un algorithme moderne ;
- protection CSRF, XSS, injections SQL et attaques courantes ;
- validation stricte des entrées ;
- limitation des tentatives et du spam ;
- sessions sécurisées ;
- permissions côté serveur ;
- isolation multi-tenant ;
- rotation et révocation des jetons QR ;
- chiffrement TLS en production ;
- secrets hors du dépôt ;
- sauvegardes automatiques ;
- journalisation des actions sensibles ;
- protection des exports ;
- politique de conservation des données ;
- suppression/anonymisation selon les obligations applicables ;
- protection contre les doubles commandes ;
- protection contre les doubles paiements ;
- idempotence des webhooks et synchronisations ;
- gestion des sessions expirées.

Ne pas conserver les données de carte bancaire. Utiliser un prestataire de paiement certifié si cette fonctionnalité est intégrée.

Les données client collectées doivent être minimales. Informer clairement sur les données nécessaires et leur usage. Les exigences légales et fiscales doivent être validées dans chaque pays de déploiement.

---

# 18. Performance et disponibilité

Objectifs de conception :
- page menu légère et rapide ;
- images optimisées et chargement différé ;
- pagination des historiques ;
- index sur les colonnes filtrées ;
- mises à jour temps réel ciblées ;
- files de tâches pour les traitements non bloquants ;
- cache des menus publiés ;
- limitation des requêtes répétitives ;
- surveillance des erreurs et de la latence ;
- sauvegardes vérifiées par des tests de restauration.

Objectifs indicatifs à vérifier en conditions réelles :
- menu utilisable sur réseau mobile faible ;
- réception d'une commande en quelques secondes lorsque le service est connecté ;
- mise à jour des écrans opérationnels sans rechargement ;
- aucune duplication en cas de double clic ou de retry ;
- reprise correcte après coupure réseau.

La disponibilité contractuelle et les objectifs de temps de réponse ne doivent être annoncés qu'après tests et dimensionnement.

---

# 19. Paramètres configurables par établissement

- nom, logo, coordonnées ;
- langue et devise ;
- fuseau horaire ;
- taxes ;
- frais de service ;
- pourboire ;
- horaires ;
- jours de fermeture ;
- commandes activées / suspendues ;
- commandes par table ;
- commandes à emporter si activées ;
- paiement à la caisse ou en ligne ;
- addition individuelle ou regroupée ;
- postes de préparation ;
- seuils de retard ;
- notifications et sons ;
- règles d'annulation ;
- règles de modification ;
- affichage des délais ;
- disponibilité par catégorie ;
- thème du menu public ;
- mode Cloud / Edge et statut de synchronisation.

Chaque paramètre doit avoir une valeur par défaut raisonnable et une validation métier.

---

# 20. Scénarios métier à couvrir

1. Un client scanne la table 08 et passe une commande : la table 08 est automatiquement enregistrée.
2. Deux clients scannent le même QR Code : leurs paniers et commandes restent indépendants.
3. Une commande contient un plat et un cocktail : chaque ligne est envoyée au bon poste.
4. Le bar marque son cocktail prêt avant la cuisine : la commande globale devient partiellement prête.
5. Le serveur livre les boissons, puis les plats : le suivi des lignes reste cohérent.
6. Un produit devient indisponible pendant que le client consulte le menu : le serveur refuse proprement la commande concernée ou demande une correction.
7. Le client clique deux fois sur « Commander » : une seule commande est créée.
8. Le serveur perd Internet : le système indique le mode dégradé et ne prétend pas qu'une commande Cloud a été reçue.
9. L'établissement possède un Edge opérationnel : les commandes locales continuent d'être traitées.
10. Internet revient : les événements locaux se synchronisent sans duplication.
11. Un employé d'un établissement tente d'accéder aux commandes d'un autre : accès refusé.
12. Un client demande l'addition : la demande apparaît sur l'écran de salle.
13. Une commande est annulée après acceptation : motif et auteur sont conservés.
14. Un paiement est envoyé deux fois : une seule opération financière est comptabilisée.
15. Le gérant clôture la caisse : le système calcule l'attendu et enregistre l'écart éventuel.
16. Une table est fermée : une nouvelle session peut être ouverte selon les règles.
17. Un QR Code est révoqué : il ne permet plus de créer une nouvelle commande.
18. Une commande reste sans réponse : elle est signalée après le seuil configuré.

---

# 21. Tests et critères d'acceptation

## 21.1 Tests unitaires

- calcul des totaux ;
- calcul taxes et frais ;
- validation des options ;
- transitions d'état ;
- disponibilité des produits ;
- permissions ;
- règles de table ;
- idempotence ;
- calcul des soldes ;
- règles de synchronisation.

## 21.2 Tests d'intégration

- création d'une commande depuis un QR Code ;
- transmission vers plusieurs postes ;
- notifications ;
- affectation d'un serveur ;
- confirmation de livraison ;
- enregistrement de paiements ;
- clôture de caisse ;
- isolation multi-tenant ;
- synchronisation Edge/Cloud.

## 21.3 Tests E2E

Scénario principal :
1. Un gérant crée un établissement.
2. Il crée une zone et une table.
3. Il génère le QR Code.
4. Il publie des catégories et produits.
5. Un client scanne le QR Code.
6. Il ajoute un produit et valide.
7. La commande apparaît sur le tableau de bord et le poste concerné.
8. La cuisine démarre la préparation.
9. La cuisine marque l'article prêt.
10. Le serveur reçoit l'alerte et livre.
11. Le client voit le statut mis à jour.
12. Le caissier enregistre le paiement.
13. Le gérant retrouve la vente dans le rapport.

## 21.4 Critères de livraison MVP

Le MVP n'est pas considéré comme terminé tant que :
- le parcours QR → commande → préparation → livraison fonctionne de bout en bout ;
- la table est automatiquement détectée ;
- les commandes ne sont pas dupliquées ;
- les postes reçoivent les bons articles ;
- les permissions sont appliquées côté serveur ;
- les totaux sont recalculés côté serveur ;
- les commandes restent historisées ;
- les tableaux de bord utilisent des données réelles ;
- les erreurs réseau sont gérées honnêtement ;
- les tests critiques passent ;
- l'installation et la configuration sont documentées.

---

# 22. Plan d'implémentation avec Claude Code

## Phase 0 — Audit et fondations
- audit du dépôt ;
- choix final de stack selon l'existant ;
- conventions de code ;
- environnement local ;
- Docker ;
- CI de base ;
- configuration et documentation.

**Livrable :** application exécutable et architecture documentée.

## Phase 1 — Identité et multi-tenancy
- authentification ;
- organisations ;
- établissements ;
- membres ;
- rôles et permissions ;
- isolation des données.

**Livrable :** un propriétaire peut créer un établissement et inviter son équipe.

## Phase 2 — Espaces, tables et QR Codes
- zones ;
- tables ;
- sessions ;
- jetons publics ;
- génération et téléchargement QR ;
- résolution sécurisée du QR.

**Livrable :** un QR Code ouvre le bon établissement et la bonne table.

## Phase 3 — Catalogue
- catégories ;
- produits ;
- images ;
- variantes ;
- suppléments ;
- disponibilité ;
- postes de préparation.

**Livrable :** un gérant peut publier et gérer le menu.

## Phase 4 — Commandes
- catalogue public ;
- panier ;
- validation ;
- snapshots de prix ;
- numérotation ;
- idempotence ;
- statuts et historique.

**Livrable :** un client peut passer une commande complète depuis son téléphone.

## Phase 5 — Opérations temps réel
- tableau de commandes ;
- KDS cuisine ;
- KDS bar ;
- événements temps réel ;
- sons et notifications ;
- traitement partiel.

**Livrable :** le personnel reçoit et traite les commandes sans rechargement.

## Phase 6 — Salle et livraison
- affectation ;
- liste des commandes prêtes ;
- confirmation de livraison ;
- plan des tables ;
- demandes d'assistance.

**Livrable :** le serveur livre la bonne commande à la bonne table.

## Phase 7 — Finance
- additions ;
- paiements manuels ;
- paiements partiels ;
- caisse ;
- rapports de base.

**Livrable :** le gérant suit les montants dus et encaissés.

## Phase 8 — PWA et robustesse réseau
- installation PWA ;
- cache ;
- gestion de connexion ;
- reprise après reconnexion ;
- file locale contrôlée ;
- tests de déconnexion.

**Livrable :** mode dégradé clairement géré.

## Phase 9 — Chat, stocks et analytics
- conversations ;
- messages ;
- stocks ;
- rapports avancés ;
- exports.

**Livrable :** expérience de gestion enrichie.

## Phase 10 — Edge et synchronisation complète
- serveur local ;
- découverte réseau ;
- certificats / DNS local ;
- synchronisation bidirectionnelle ;
- gestion des conflits ;
- sauvegardes et restauration.

**Livrable :** fonctionnement opérationnel local pendant une coupure Internet, avec synchronisation Cloud au retour.

## Phase 11 — Préproduction et lancement
- tests de charge ;
- audit sécurité ;
- sauvegardes ;
- monitoring ;
- documentation ;
- formation ;
- pilote dans un établissement réel ;
- corrections issues du terrain.

Ne pas lancer simultanément toutes les phases. Valider le MVP dans un établissement pilote avant de généraliser.

---

# 23. Déploiement et exploitation

## 23.1 Cloud

Déployer sur un VPS adapté avec :
- reverse proxy HTTPS ;
- application ;
- PostgreSQL ;
- Redis ;
- worker de queue ;
- serveur WebSocket ;
- stockage média ;
- sauvegardes externes ;
- supervision.

Hostinger VPS peut être envisagé si le dimensionnement, les sauvegardes et les compétences d'administration le permettent. Le choix de l'hébergeur ne doit pas être codé dans l'application.

## 23.2 Environnements

- local ;
- test / CI ;
- staging ;
- production.

Aucune donnée réelle de production dans les environnements de test sans anonymisation.

## 23.3 Sauvegardes

- sauvegarde quotidienne de la base ;
- sauvegarde des fichiers ;
- rétention configurable ;
- stockage hors du serveur principal ;
- chiffrement ;
- test régulier de restauration ;
- sauvegarde locale Edge en mode déconnecté.

Une sauvegarde non testée ne doit pas être considérée comme une garantie de récupération.

## 23.4 Documentation à livrer

- README installation ;
- variables d'environnement ;
- architecture ;
- modèle de données ;
- API ;
- rôles et permissions ;
- procédures de sauvegarde ;
- procédures de restauration ;
- déploiement ;
- mode hors ligne et limites ;
- guide gérant ;
- guide serveur ;
- guide cuisine/bar ;
- guide administrateur plateforme.

---

# 24. Décisions produit retenues

Pour éviter de bloquer le développement sur des arbitrages secondaires, appliquer les décisions suivantes :

| Sujet | Décision |
|---|---|
| Produit | SaaS B2B multi-établissements |
| Cibles | Restaurants, bars, lounges, boîtes de nuit, hôtels et lieux avec tables/places |
| Accès client | QR Code, sans compte obligatoire |
| Identification de table | Automatique par jeton QR sécurisé |
| Commandes multiples | Plusieurs clients et commandes par table/session |
| Préparation | Postes séparés cuisine, bar et autres |
| Workflow | États de commande et de lignes distincts |
| Notifications | Temps réel dans les interfaces, puis push/SMS en option |
| Chat | Attaché à la commande, prévu après le cœur MVP |
| Paiement MVP | Paiement à la caisse enregistré par le personnel |
| Finance | Commande, addition, paiement et caisse séparés |
| Stock | Disponibilité manuelle MVP, stock avancé ensuite |
| Architecture | Monolithe modulaire |
| Multi-tenancy | Isolation logique stricte |
| Mode réseau | Cloud + PWA dégradée ; Edge local pour le vrai hors-ligne |
| Interface | Mobile-first client, tablette-first opérations, desktop gestion |
| Langue initiale | Français, architecture multilingue |
| Déploiement | VPS Linux / Docker, hébergeur interchangeable |

---

# 25. Points de vigilance et risques

1. **QR Code et mauvais rattachement de table** : le jeton doit être signé/opaque et vérifié côté serveur.
2. **Commandes fantômes** : ne confirmer au client qu'après persistance réelle côté serveur.
3. **Double clic / réseau instable** : idempotence obligatoire.
4. **Bruit des notifications** : sons configurables et notifications ciblées.
5. **Affluence** : écrans de préparation adaptés aux volumes élevés.
6. **Commandes multi-postes** : suivre les lignes séparément.
7. **Addition partagée** : ne pas confondre commande et facture.
8. **Paiements** : aucune modification silencieuse d'une transaction confirmée.
9. **Mode hors ligne** : ne pas le promettre sans serveur Edge et réseau local.
10. **Données de plusieurs établissements** : isolation testée à tous les niveaux.
11. **Adoption du personnel** : interface simple, formation et procédures de secours.
12. **Matériel** : tester sur téléphones Android modestes, tablettes et imprimantes réellement utilisés.
13. **Fiscalité** : les règles de TVA/taxes et les exigences de facturation varient selon les pays.
14. **Dépendance fournisseur** : paiement, SMS, stockage et hébergement doivent rester abstraits.
15. **Pannes** : définir un mode de secours papier ou caisse locale en cas de panne totale.

---

# 26. Indicateurs de réussite produit

Mesurer :
- temps moyen entre commande et acceptation ;
- temps moyen de préparation ;
- temps entre « prêt » et « livré » ;
- taux de commandes annulées ;
- taux d'erreurs / réclamations ;
- nombre de commandes par table ;
- panier moyen ;
- chiffre d'affaires par période ;
- taux d'utilisation du QR Code ;
- temps de réponse du personnel ;
- nombre de commandes en retard ;
- disponibilité du service ;
- taux de synchronisation Edge réussie ;
- taux de commandes dupliquées (objectif : zéro).

Les indicateurs doivent être calculés sur des événements fiables et documentés.

---

# 27. Consigne finale à Claude Code

Construis une plateforme réellement opérationnelle, pas une maquette composée de pages statiques.

La priorité absolue est le parcours suivant :

**Créer un établissement → configurer ses tables → générer les QR Codes → publier le menu → permettre au client de commander → transmettre la commande au bon poste → préparer → notifier → livrer à la bonne table → encaisser → retrouver les données dans le tableau de bord.**

Avant de développer chaque module :
1. lire ce cahier des charges ;
2. vérifier les dépendances avec les modules existants ;
3. définir les règles métier et les permissions ;
4. concevoir les migrations et contrats API ;
5. implémenter le parcours complet ;
6. écrire les tests ;
7. vérifier l'interface sur mobile et tablette ;
8. documenter les limites restantes.

**Ne commence pas par le mode Edge avancé.** Réussis d'abord le parcours Cloud complet et le mode dégradé PWA. Ensuite, développe le serveur local avec une vraie stratégie de synchronisation et de résolution des conflits.

Le résultat attendu est une plateforme robuste, rapide, agréable à utiliser, extensible et suffisamment simple pour qu'un établissement puisse l'adopter sans bouleverser toute son organisation.
