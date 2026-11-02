# Commandes revendeur multi-types

L’assistant comporte deux écrans : le panier et la confirmation. Les quantités de chapelets sont saisies directement à côté des visuels du catalogue ; une quantité positive sélectionne le type, zéro le retire. Les types épuisés sont désactivés, illustrés en gris et classés après les types disponibles. Le modal utilise toute la largeur de l’écran. Un chapelet contient cinq SIM. La confirmation crée un seul `Commande` et un seul numéro, avec des `CommandeItem` pour les produits demandés. Les `LignesCommande` restent les cartes physiques affectées lors de la préparation.

Les quotas restent ceux du revendeur. Les types partageant une même dénomination partagent aussi son quota. La création verrouille le revendeur et enregistre commande, produits et consommation dans une transaction. Le brouillon de confirmation possède un identifiant unique en base pour rendre les nouvelles tentatives idempotentes.

La préparation verrouille la commande puis le stock. Chaque scan complète uniquement le type attendu. Une commande reste en cours tant que toutes les lignes ne sont pas préparées. La préparation automatique ne prend que les cartes restantes et annule toute nouvelle affectation si un type manque.

Les prix TTC du catalogue sont figés par produit lors de la confirmation. La facturation mensuelle existante reprend ces lignes et décompose leur TTC en HT et TVA à 20 %, avec arrondi au centime par ligne. Les anciennes commandes sans produits demandés utilisent leur traitement historique. Les cadeaux conservent leurs règles de facturation et d’avoir.

## Installation

Appliquer `Version20261028190000` avec les migrations Doctrine avant d’utiliser la sélection multiple. Cette migration ajoute `commande_item`, rend l’ancien type principal nullable et ajoute l’identifiant de confirmation. Elle ne transforme ni ne supprime les commandes existantes. Le retour arrière est volontairement interdit afin de préserver les commandes multi-types.

## Vérification

Les tests `GroupedResellerOrderTest`, `AsyncWorkspaceTest` et `order_wizard.test.mjs` couvrent la sélection multiple, les quotas, les reprises de confirmation, les scans, les annulations transactionnelles et les montants de facture. Les tests HTTP utilisent `DATABASE_URL=sqlite:///:memory:` et une base créée pour chaque test. Le serveur de démonstration peut utiliser une nouvelle fixture SQLite via `SB_BROWSER_DATABASE`.
