# 07 — Catalogue : menu, options, postes et taxes

> Phase 3 (cahier §6, §9.1, §14.3, §19 ; décision D2)
> Règles numérotées à la suite de [06-salle-tables-qr.md](06-salle-tables-qr.md).

## 1. Modèle

```
Établissement ──< Catégorie ──< Sous-catégorie
      │               └──< Produit ──< Groupe d'options ──< Option
      │                       ├──< Plage horaire de disponibilité
      │                       └──< Restriction de zone
      ├──< Poste de préparation (cuisine, bar, pâtisserie, caisse/retrait, autre)
      └──< Règle de taxe
```

Modules :
- `Catalog` : catégories, produits, options, disponibilités, postes, images, version du catalogue ;
- `PricingTaxes` : règles de taxe et calcul.

## 2. Permissions ajoutées

| Clé | Autorise | Rôles système |
|---|---|---|
| `catalog.view` | Voir le catalogue complet, brouillons compris | Gérant, Responsable de salle, Serveur, Caissier, Cuisine, Bar, Gestionnaire de stock, Auditeur |
| `catalog.manage` | Créer et modifier catégories, produits, options, postes et images ; publier ou masquer un produit | Gérant, Gestionnaire de stock |
| `products.toggle_availability` | Marquer un produit ou une option « épuisé » ou « disponible » (§6.4) | Gérant, Responsable de salle, Serveur, Cuisine, Bar, Gestionnaire de stock |
| `taxes.manage` | Gérer les règles de taxe et le mode TTC/HT | Gérant |

## 3. Règles

### Catégories
- **R44** — Deux niveaux au plus : catégorie et sous-catégorie. Le nom est unique parmi les catégories de même niveau, sans tenir compte de la casse. Statut `active` ou `hidden`, ce qui répond à « disponibilité par catégorie » (§19).
- **R45** — Une catégorie ne se supprime que si elle ne contient ni sous-catégorie ni produit.

### Produits
- **R46** — Les noms et descriptions sont traduisibles (`{"fr": "…", "en": "…"}`). Le texte dans la langue de l'établissement est obligatoire.
- **R47** — Le prix est saisi en décimal (« 6500 », « 12.50 ») et stocké en **entier**, dans l'unité mineure de la devise. Il est positif ou nul, sans arrondi silencieux. La devise est celle de l'établissement. **La devise d'un établissement ne peut plus changer dès qu'il a un produit.**
- **R48** — Statuts :
  - `hidden` : brouillon ou masqué. C'est le **statut par défaut à la création** ;
  - `available` ;
  - `sold_out` : temporairement épuisé.

  **Publier** = passer de `hidden` à `available`, avec `catalog.manage`. Passer de disponible à épuisé et inversement demande `products.toggle_availability`.
- **R49** — Un produit n'est **commandable** que si toutes ces conditions sont réunies :
  - il est `available` ;
  - sa catégorie, et sa catégorie parente le cas échéant, sont actives ;
  - on se trouve dans l'une de ses plages horaires, s'il en a ;
  - la zone de la table est autorisée, s'il a des restrictions de zone.

  L'ouverture des commandes de l'établissement s'y ajoute en Phase 4.
- **R50** — Plages horaires : jour ISO de 1 (lundi) à 7, heure de début et heure de fin, dans le **fuseau de l'établissement**. Une fin antérieure au début **franchit minuit** et appartient au jour de début, par exemple vendredi de 22:00 à 04:00 pour un lounge. Un produit peut avoir plusieurs plages. Sans plage, il est disponible à toute heure.
- **R51** — Restrictions de zone : sans restriction, toutes les zones sont autorisées. Avec des restrictions, seules les zones listées le sont, par exemple les bouteilles servies uniquement en VIP.

### Options (§6.2)
- **R52** — Groupe d'options : sélection unique ou multiple, obligatoire ou facultatif, avec un minimum et un maximum de choix. Contraintes :
  - sélection unique ⇒ maximum = 1 ;
  - groupe obligatoire ⇒ minimum ≥ 1 ;
  - 0 ≤ minimum ≤ maximum ≤ nombre d'options.
- **R53** — Option : nom traduisible, supplément de prix **positif ou nul**, statut `available` ou `sold_out`. Au plus 20 groupes par produit et 50 options par groupe.
- **R54** — Les options d'un produit s'enregistrent **en un seul envoi**, qui remplace la liste précédente, dans une transaction. Les commandes passées conservent une copie figée des options (Phase 4).

### Postes de préparation (§6.3)
- **R55** — Types : `kitchen` (cuisine), `bar`, `pastry` (pâtisserie), `pickup` (caisse / retrait) et `other`. Un établissement a **au plus un poste par défaut**. Le premier poste créé le devient automatiquement.
- **R56** — Un produit est routé vers son poste, ou à défaut vers le poste par défaut. **On ne peut pas publier un produit qui n'a aucun poste** : la configuration est validée à la publication.
- **R57** — Un poste utilisé par un produit, ou désigné par défaut, ne se supprime pas. On le désactive ou on réaffecte d'abord.

### Taxes (§9.1 ; décision D2)
- **R58** — Une règle de taxe a un nom et un taux de 0 à 100 %, à deux décimales près (stocké en points de base : 19,25 % = 1925). Il y a au plus une règle par défaut. Un produit sans règle utilise la règle par défaut. Sans règle par défaut, la taxe est de 0.
- **R59** — Paramètre `pricing.prices_include_tax`, **à `true` par défaut (prix TTC)**, selon la décision D2.
  - Prix TTC : taxe = arrondi(montant × taux ÷ (1 + taux)).
  - Prix HT : taxe = arrondi(montant × taux).
  - L'arrondi se fait **par ligne**, au plus proche, la moitié vers le haut, dans l'unité mineure.
- **R60** — Une règle utilisée par un produit ne se supprime pas : on l'archive (`inactive`), et elle ne peut plus être attribuée.
- **R61** — Aucun taux n'est préchargé : ils varient selon le pays (§17, §25.13) et sont saisis par l'établissement.

### Images (§18)
- **R62** — Formats acceptés : JPEG, PNG ou WebP, de 5 Mo au plus et de 200 px de côté au minimum. Les images sont **réencodées en WebP**, en 1200 px et 400 px. Le réencodage **supprime les métadonnées** (EXIF, coordonnées GPS d'une photo prise au téléphone). Le traitement se fait dans la file de tâches, et l'image apparaît une fois prête.
- **R63** — Les images sont servies par `/media/…` avec un cache long, car leur nom change à chaque nouvelle image. Cela fonctionne sur disque local comme sur stockage S3.

### Version et audit
- **R64** — Toute modification du catalogue incrémente la **version du catalogue** de l'établissement. Les commandes la mémoriseront (Phase 4, §12.4).
- **R65** — Sont journalisés :
  - création, modification et suppression de catégorie, de produit, de poste et de taxe, avec le prix avant et après ;
  - publication, masquage et passage à « épuisé » ;
  - remplacement des options.

## 4. Paramètre d'établissement introduit (§19)

| Clé | Valeurs | Défaut | Permission |
|---|---|---|---|
| `pricing.prices_include_tax` | booléen | `true` (TTC) | `taxes.manage` |

## 5. Limites connues à la fin de la Phase 3

| Limite | Traitement prévu |
|---|---|
| Le menu n'est pas encore visible des clients : le catalogue public, mis en cache, arrive en Phase 4 avec la commande | Phase 4 |
| Le calcul de taxe (R59) est écrit et testé, mais ne sert pas encore : il s'appliquera aux lignes de commande | Phase 4 |
| L'ordre d'affichage se règle par un numéro, sans glisser-déposer | Amélioration d'interface ultérieure |
| La photo d'une catégorie est prise en charge par l'API, mais pas encore dans l'interface | Lors de la mise en forme du menu public (Phase 4) |
| Aucun taux de taxe préchargé, car le pays pilote n'est pas encore confirmé (D2) | Saisie par l'établissement ; à confirmer avant le pilote |
| Sur un poste sans file de tâches active (`QUEUE_CONNECTION=database` sans `queue:work`), les photos restent « en cours d'optimisation » | `php artisan dev` lance la file ; en production, le service `queue` de `compose.yaml` |
