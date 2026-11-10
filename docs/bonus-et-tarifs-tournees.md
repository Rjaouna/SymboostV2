# Annulation des bonus et audit des tarifs de tournée

Intervention du 8 novembre 2026. Les changements sont locaux ; aucune action n’a
été exécutée sur la production.

## Annulation d’une attribution

- Un bonus peut être annulé uniquement avant toute consommation, même partielle.
- Son montant est retiré du solde du revendeur dans la même transaction que son annulation.
- Son historique reste visible : montant, consommation, statut, date et administrateur ayant annulé.
- Ajouter ensuite d’autres crédits ne rend jamais annulable une attribution déjà utilisée.
- Une seconde soumission de la même annulation n’effectue aucun nouveau débit.
- L’administrateur voit une action active pour un bonus annulable, sinon une action
  désactivée avec une explication accessible au survol et au clavier.
- Les contrôles serveur restent obligatoires : rôle administrateur, CSRF, bénéficiaire,
  consommation et solde, même si le formulaire affiché auparavant était encore actif.

`BonusLedger` centralise consommation et annulation. Le bénéficiaire puis les
attributions sont verrouillés avant modification. Un échange de bonus attribue la
consommation aux crédits suivis dans l’ordre d’attribution, après le crédit d’accueil
et les soldes historiques non ventilés. Tous les montants sont calculés en centimes.
Les échanges conservent les quotas et réductions existants.

Les anciens bonus ont une consommation individuelle inconnue : la migration laisse
`consumed_cents` à `NULL`. Ils affichent « Historique non détaillé » et ne sont pas
annulables automatiquement. Un solde global positif ne prouve pas qu’une attribution
historique est intacte. Aucune consommation passée n’est inventée lors de la migration.

## Limitations : périmètre réservé aux tournées

Les limitations sont des **paliers tarifaires de SIM vendues en tournée**, par client
et par type de carte. Elles ne remplacent pas les quotas de commandes en chapelets.
Le compteur reste cumulé depuis sa dernière remise à zéro ; commencer une nouvelle
tournée ne le remet pas automatiquement à zéro.

Corrections apportées :

- Calcul unique en centimes pour le total de la vente et ses lignes de SIM, y compris
  lorsqu’un chapelet traverse plusieurs paliers.
- Prise en compte du conditionnement réel de chaque type : par exemple 5 ou 10 SIM.
- Addition des anciennes lignes de consommation du même client/type, au lieu de
  retenir arbitrairement une seule ligne.
- Refus des seuils en double pour le même type, des seuils invalides et des prix
  négatifs ou comportant des fractions de centime ; protection concurrente et index unique.
- Recherche du prochain seuil corrigée ; retour au prix catalogue après le dernier seuil.
- Affichage des tranches cumulées : un seuil à 5 puis à 10 signifie cartes 1 à 5,
  puis cartes 6 à 10, soit 5 SIM dans chacune des deux tranches.
- Regroupement par identifiant du type, avec opérateur affiché, pour séparer les noms
  identiques. Les anciennes règles sans type s’affichent sans provoquer une erreur.
- Messages de validation visibles dans les formulaires et intitulé « Tarifs de tournée ».

Exemple contrôlé : consommation précédente de 3 SIM, seuils 5 à 1 € et 10 à 2 €,
catalogue à 3 €. Un chapelet de 5 SIM coûte `2 × 1 + 3 × 2 = 8 €` ; le suivant
coûte `2 × 2 + 3 × 3 = 13 €`.

Des tests distincts vérifient que ces paliers ne modifient pas les commandes en ligne,
les échanges de bonus ou le parcours comptoir simple. La qualification HT/TTC des
anciens parcours reste une décision métier à confirmer ; elle n’est pas modifiée ici.

## Migration et déploiement

La migration `Version20261108210000` ajoute le suivi des consommations, la date et
l’auteur de l’annulation ainsi que l’unicité des seuils par type. Elle est appliquée
à la base MySQL locale `symboostbdd`.

Si des seuils sont déjà en double, elle s’arrête avant de modifier le schéma. Il faut
alors décider quels tarifs conserver, puis la relancer ; aucun tarif n’est supprimé
arbitrairement. Le retour arrière supprimant le suivi comptable est volontairement interdit.

Déployer les sources et `composer.lock` ensemble, installer les dépendances verrouillées,
puis exécuter les migrations et reconstruire cache et ressources :

```sh
APP_ENV=prod APP_DEBUG=0 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
php bin/console doctrine:migrations:migrate --env=prod --no-interaction
php bin/console cache:clear --env=prod
php bin/console asset-map:compile --env=prod
```

## Vérifications

| Contrôle | Résultat |
| --- | --- |
| Suite PHP complète | 361 cas : 356 réussis sur SQLite en mémoire, 5 réservés à MySQL ; 2 540 assertions, aucun échec. |
| Concurrence MySQL | Les 5 cas réservés exécutés et réussis séparément ; 42 assertions. Inclut consommation contre annulation, double annulation et créations concurrentes du même seuil. |
| JavaScript | 70 tests réussis ; l’annulation conserve la ligne d’historique après rafraîchissement AJAX. |
| Configuration et vues | 208 vues Twig, 23 fichiers YAML, conteneur et associations Doctrine valides. |
| Migration | Conservation des anciennes attributions et arrêt sur doublons tarifaires vérifiés. |
| Interface | Contrôle visuel local des statuts et actions des bonus ; séparation des types Syma/SFR homonymes et tranches correctes. |

Les tests utilisent des bases isolées et une messagerie désactivée. Ils couvrent aussi
les consommations partielles, le crédit d’accueil, les historiques inconnus, les
refus de permission et CSRF, les dépassements de palier et l’annulation d’une transaction
échouée. Les bases MySQL temporaires sont supprimées après les tests.
