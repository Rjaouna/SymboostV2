# Commandes à livrer

La page `/management/admin/users-with-orders` reprend la maquette validée :
clients dans des volets dépliables, avatars colorés, totaux de commandes et de
cartes, statuts, tableau compact et actions de scan. Les totaux proviennent des
commandes ouvertes réelles ; le premier client est ouvert à l'arrivée.

Un seul DataTable commun recherche et pagine les clients, en incluant leurs
numéros de commande et détails. Les tableaux internes utilisent
`data-sb-table="static"` pour partager ces contrôles au lieu de créer une barre
de recherche et une pagination dans chaque volet. La recherche ouvre le premier
client correspondant, même si son volet était fermé. Sur mobile et tablette,
le récapitulatif se répartit sur plusieurs lignes et seul le tableau des
commandes défile horizontalement.

Les cases permettent de scanner une sélection du même client. L'action d'une
ligne cible cette commande. Les IDs sélectionnés sont conservés pour l'ouverture,
les actualisations et les scans ; le serveur vérifie leur format et limite
l'affectation au client et aux commandes ouvertes de la sélection. Une sélection
terminée ne bascule jamais sur une autre commande. L'ancien poste de scan sans
sélection conserve son fonctionnement sur les commandes ouvertes du client.
Les autorisations administrateur, CSRF, formats, quantités et contrôles de stock
restent appliqués par le parcours de préparation.

Le chargement utilise deux projections SQL, indépendamment du nombre de clients,
pour les commandes ouvertes et leurs noms de produits. Les noms figés lors de la
commande sont utilisés lorsqu'ils existent. Aucun utilisateur sans commande
ouverte n'est chargé pour cette liste.

Vérification du 11 novembre 2026 :

- 42 tests ciblés réussis, 212 assertions, dont sélection, séparation des clients,
  absence de bascule et borne de deux requêtes avec neuf clients.
- Suite PHP : 444 cas, 439 réussis, 5 tests de concurrence MySQL non exécutés ;
  2 992 assertions.
- JavaScript : 75 tests réussis, dont sélection partielle et sélection du client.
- Navigateur : sélection multiple, poste de scan limité aux deux commandes choisies,
  recherche d'une commande dans un client fermé, écran standard et largeurs de
  900 et 390 pixels ; aucun débordement horizontal de la page.
- Revue visuelle sur une base SQLite de démonstration séparée. Aucun ajout de
  commande ou mouvement de stock dans les données habituelles de l'application.

## Vérification sur l'adresse locale utilisée

L'aperçu séparé ne suffisait pas à valider le serveur HTTPS déjà lancé. Sur
`https://127.0.0.1:8000`, le cache AssetMapper contenait un graphe d'imports ancien :
la nouvelle feuille de style n'était pas déclarée dans l'importmap. Sa requête
retournait HTTP 404 et empêchait aussi l'exécution de l'entrée JavaScript.

Le cache de développement a été régénéré avec `php bin/console cache:clear --env=dev`.
Le HTML servi référence maintenant `delivery_orders` et son import CSS ; la feuille
de style et le contrôleur sont renvoyés en HTTP 200. La page a été rechargée et
contrôlée dans l'onglet Chrome de l'utilisateur, sur cette adresse et avec ses
données existantes : panneau rose, avatar, badges, recherche et pagination visibles,
sélection d'une commande fonctionnelle puis retirée. Aucun scan n'a été soumis.

Après l'ajout de nouveaux assets pendant que le serveur tourne, vérifier le HTML
et les réponses des assets sur l'instance réellement utilisée ; si le graphe reste
ancien, régénérer son cache avant de valider le rendu.
