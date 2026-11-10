# Conditionnement des cartes SIM par type

Un [audit global complémentaire](audit-global-2026-11-08.md) décrit les corrections
et vérifications effectuées ensuite, notamment les tests de concurrence MySQL.

## Configuration

Dans **Types de cartes**, créer un type en indiquant son nom, son opérateur facultatif,
son prix par SIM et son nombre de cartes par chapelet (entier de 1 à 1 000).
Le code interne reste généré automatiquement. Exemple : Syma Mobile à 5 cartes,
SFR à 10 cartes. Le nom ou l’opérateur ne déclenche aucune conversion automatique.

Les quotas et les échanges de bonus restent exprimés en chapelets **par type**.
Le prix d’un chapelet est le prix unitaire net après remise, multiplié par son
conditionnement. Les cadeaux restent hors quota, facturés HT + TVA de 20 %,
avec un avoir intégral, selon le mécanisme existant.

Une commande peut contenir plusieurs conditionnements. Par exemple, deux
chapelets de 5 SIM et trois de 10 SIM donnent 5 chapelets et 40 SIM. La fenêtre
du quota calcule également son total de SIM en pondérant chaque type.

## Protection de l’historique

Le conditionnement est enregistré sur les chapelets physiques, commandes et
lignes, compteurs de bonus, campagnes et gains. Il n’est pas recalculé à partir
du catalogue lors de la lecture de l’historique.

Le formulaire verrouille le conditionnement d’un type utilisé : stock, commandes,
consommations, campagnes ou références comptables. Créer un nouveau type pour
un nouveau format. Un type sans activité reste modifiable. Une vérification
transactionnelle protège aussi les modifications faites depuis un formulaire ancien.
Les compteurs automatiques vides peuvent adopter le nouveau format à leur première
consommation. Un compteur contenant de l’activité refuse une réinterprétation.

La confirmation d’une commande compare également le conditionnement au devis
serveur : un ancien récapitulatif ne peut pas confirmer silencieusement un autre format.
Les valeurs envoyées par JavaScript ne font jamais autorité.

## Stock et imports

Le scanner de création génère exactement le nombre de SIM du type, dans une
transaction avec verrouillage du type. La préparation refuse un chapelet incomplet
ou d’un format incompatible avec la commande. Les ventes comptoir utilisent
également le conditionnement enregistré sur le chapelet.

L’import CSV accepte les lots partiels déjà autorisés par l’application, mais
refuse tout dépassement de capacité. Le contrôle compte les SIM en production et
en attente sans compter deux fois les lignes déjà migrées. Les chapelets existants
sont verrouillés avant ce contrôle.

## Migration et mise en production

L’opérateur est désormais choisi parmi les formats configurés, avec une véritable
liaison et une vérification des codes de nouveau stock. Voir la mise à jour
[Opérateurs et formats de chapelets](operateurs-et-formats-chapelets.md) et sa
migration complémentaire `Version20261108220000`. Le conditionnement reste un réglage
indépendant de cette sélection.

Migration : `DoctrineMigrations\Version20261108170000`.

Elle ajoute l’opérateur et les conditionnements, sans supprimer de données.
Tous les enregistrements existants reçoivent la valeur historique 5. Elle a été
appliquée le 8 novembre 2026 sur **symboostbdd, 127.0.0.1**, uniquement.

Sur chaque autre environnement, déployer les sources puis exécuter la migration
avec le processus habituel avant de rétablir le trafic applicatif :

```sh
php bin/console doctrine:migrations:migrate --no-interaction --env=prod
php bin/console cache:clear --env=prod
php bin/console asset-map:compile --env=prod
```

Contrôler les autres migrations en attente avant ce déploiement. Un retour arrière
qui supprimerait ces colonnes est volontairement interdit après utilisation de
formats différents, afin de ne pas perdre leur historique.

## Audit et validation du 8 novembre 2026

- Suite PHP complète sur SQLite isolé : **289 tests, 2 205 assertions, 288 réussis,
  1 ignoré**, aucune erreur ni échec. Le test ignoré est le test MySQL explicite
  de réclamations concurrentes (`SURPRISE_MYSQL_TEST=1`), qui nécessite une base dédiée.
- JavaScript : **68 tests réussis**. Formats mixtes, calcul de remise, validation
  d’un conditionnement invalide et rafraîchissement pondéré du quota couverts.
- **207 vues Twig** valides ; conteneur Symfony et associations Doctrine valides.
- Migration exécutée et conservation des valeurs historiques vérifiées sur SQLite ;
  SQL MySQL généré testé ; migration réellement appliquée à la base MySQL locale.
- Parcours ajoutés : création et modification d’un type inutilisé, refus des
  formats invalides, verrouillage d’un type utilisé, devis devenu obsolète, commande
  mixte, quotas, bonus et avoirs, cadeaux et documents, scanner à 10 cartes,
  refus d’un lot incomplet et débordement CSV.
- Vérification visuelle dans le navigateur sur une base de démonstration isolée :
  saisie de quantités mixtes et récapitulatif, 40 SIM, 90 € avant remise,
  remise de 18 €, net 72 €. Aucune commande finale créée par ce contrôle visuel.
  L’outil de redimensionnement du navigateur étant indisponible pendant cette session,
  le contrôle visuel mobile reste à réaliser.
- Recherche des anciens calculs fixes dans les services, contrôleurs, vues et
  JavaScript : remplacés sur les parcours de chapelets. Les valeurs par défaut
  historiques et les opérations de conversion de TVA `5/6` sont conservées.

### Écarts de schéma préexistants relevés

La validation du schéma MySQL complet n’est pas vierge. Le SQL de comparaison
ne demande **aucune modification des nouvelles colonnes**. Il signale les tables
de séquences et de suivi des migrations gérées hors ORM, des index personnalisés
ou nommés différemment, ainsi que des définitions antérieures de `revision`,
`must_change_password` et `last_active_at`. Ces champs n’ont pas été modifiés
par le présent changement.

Ne pas exécuter automatiquement `doctrine:schema:update --force` : son SQL propose
notamment de supprimer des tables de séquences nécessaires à la facturation.
Ces écarts méritent un chantier séparé de rapprochement ORM/migrations. Les tests
de non-régression passent ; cela ne constitue pas une certification de production
ni un test exhaustif de toutes les configurations d’hébergement.
