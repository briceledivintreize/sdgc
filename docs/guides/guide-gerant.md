# Guide du gérant

*Pour le propriétaire et le gérant d'un établissement. Espace professionnel : `https://<votre-domaine>/pro`. Les noms entre guillemets sont ceux des écrans.*

## 1. Mettre l'établissement en place (une fois)

1. **Créer votre compte** : « Créer mon compte », avec un e-mail ou un téléphone au format international (`+228 90 12 34 56`).
2. **Créer l'établissement** :
   - nom et type ;
   - choisissez le **pays** : la devise et le fuseau horaire se remplissent seuls (Togo : franc CFA, Lomé), et vous pouvez les modifier ;
   - les commandes restent **suspendues** tant que vous ne les ouvrez pas.
3. **Menu → « Postes et taxes »** :
   - créez vos postes de préparation (Cuisine, Bar…) ;
   - créez votre taxe, en cochant « taxe par défaut ». Faites confirmer le taux par votre comptable.

   Les prix sont saisis **taxes comprises**.
4. **Menu** :
   - créez vos catégories (Plats, Boissons…), puis vos produits : nom, prix, poste de préparation, options (accompagnement, suppléments) et photo ;
   - un produit reste un **brouillon**, invisible des clients, tant que vous ne cliquez pas « Publier » ;
   - « Épuisé » le retire de la vente sans le supprimer.
5. **Salle** :
   - créez vos zones (Terrasse, Salle…), puis vos tables ;
   - pour chaque table, « Générer le QR Code ». Imprimez la « Planche PDF à imprimer » et collez chaque QR sur sa table ;
   - « QR de test » crée un QR qui permet d'essayer le parcours client sans créer de vraie commande.
6. **Équipe** :
   - « Inviter une personne », avec le rôle qui convient : serveur, caissier, cuisine, bar, responsable de salle, gestionnaire de stock… ;
   - la personne reçoit un lien et choisit son mot de passe ;
   - chaque rôle ne voit que ce dont il a besoin.
7. **Postes** : attribuez à chaque employé de cuisine ou de bar le poste où il travaille.
8. **Vue d'ensemble → « Ouvrir les commandes »** : les clients peuvent alors commander depuis le QR Code de leur table.

Avant d'ouvrir, faites un essai complet avec le QR de test : scanner, commander, préparer, servir, encaisser.

## 2. Pendant le service

- **Commandes** (tableau en direct) :
  - « Accepter » ou « Refuser » (avec un motif, que le client voit) ;
  - « Mettre en attente », « Marquer urgente », « Annuler la commande » (motif obligatoire, visible par le client).

  Les commandes en retard sont signalées selon vos seuils.
- **L'indicateur de connexion** est toujours visible. « En direct » : tout arrive sans recharger. Sinon, l'écran s'actualise de lui-même et l'annonce.
- **Service** : ce qui est prêt et à quelle table, les demandes des clients (appel serveur, addition), le plan de salle.
- **Messages** : les clients peuvent vous écrire depuis le suivi de leur commande. Répondez, puis « Clore l'échange » quand c'est réglé. **Un message ne modifie jamais une commande** : agissez depuis les écrans de commande.
- **La cloche** regroupe vos notifications : nouveau message, stock bas, problème signalé…
- **Suspendre les commandes** (Vue d'ensemble) arrête les nouvelles commandes. Le menu reste consultable.

## 3. Caisse et fin de journée

1. **Caisse → « Ouvrir la caisse »** avec le fond de caisse.
2. Pour chaque table, « Préparer l'addition », puis « Encaisser » : espèces, carte au terminal, Mobile Money. Le paiement en ligne n'existe pas dans l'application.
3. Une erreur ? « Annuler » ou « Rembourser » un paiement, toujours avec un motif. **Un paiement n'est jamais supprimé.**
4. En fin de journée, « Clôturer la caisse » : comptez le tiroir et saisissez le montant. En cas d'écart, une explication est obligatoire.

## 4. Suivre l'activité

- **Vue d'ensemble** : le tableau de bord du jour (commandes, ventes, encaissé, restant dû, activité des postes et des serveurs, alertes de stock).
- **Rapports** :
  - les indicateurs de la période, avec leurs définitions ;
  - la **Performance** : délais d'acceptation, de préparation et de service, taux d'annulation, retards ;
  - les **exports CSV** : ventes, paiements, caisse. Ils sont journalisés et sans donnée personnelle des clients.
- **Stocks** : vos articles et leur seuil d'alerte, les réceptions et les pertes, les inventaires. Une alerte « stock bas » arrive **une fois**, quand le seuil est franchi.
- **Journal** : qui a fait quoi, et quand (actions sensibles).

## 5. Données des clients

- Les clients n'ont pas de compte. Leur nom et leur téléphone sont **facultatifs**, et effacés automatiquement **90 jours** après la commande.
- Si un client demande l'effacement immédiat :
  - ouvrez une de ses commandes, puis « Effacer les données du client… » ;
  - indiquez le motif ;
  - cochez au besoin « Toutes les commandes passées avec ce téléphone ».

  L'action est irréversible et journalisée ; les montants restent.
- N'écrivez pas de nom de client dans les motifs ou les signalements.

## 6. En cas de panne

- **Internet coupé** :
  - les clients gardent le menu déjà ouvert, mais **aucune commande ne peut partir** : l'application le dit clairement ;
  - prenez les commandes **sur papier** et encaissez à la caisse comme d'habitude ;
  - le serveur local (Edge), qui permettra de continuer sans Internet, est en cours d'étude.
- **Une tablette ne se met plus à jour** : vérifiez l'indicateur de connexion, puis rechargez la page. Les données ne sont jamais perdues : l'écran se resynchronise tout seul.
