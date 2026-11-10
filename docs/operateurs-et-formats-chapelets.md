# Opérateurs et formats de chapelets

Mise à jour du 8 novembre 2026.

## Comportement

Le champ **Opérateur** d’un type de carte est une liste des noms des formats de
chapelets existants. La sélection enregistre une relation avec leur identifiant,
plutôt qu’une copie du nom. Renommer un format actualise donc le nom affiché sur
les types et dans les espaces qui utilisent leur opérateur.

- La sélection est obligatoire dans les formulaires administratifs.
- Seuls les formats actifs peuvent recevoir une nouvelle affectation.
- Un format inactif déjà sélectionné reste visible, avec la mention « inactif »,
  et peut être conservé lors d’une modification du type.
- Dès qu’un type lié a une activité ou un historique, son opérateur est verrouillé,
  comme son conditionnement. Pour un autre opérateur, créer un nouveau type.
- Un ancien type sans liaison peut être rattaché à un format si tous ses chapelets
  existants correspondent à ce format. Un mauvais rattachement est refusé sans
  enregistrer les autres modifications du formulaire.

Le **nombre de SIM par chapelet reste distinct**. Choisir SFR n’impose pas une
quantité : le format décrit le code scanné, et le type définit le conditionnement.
Les quotas restent exprimés en chapelets.

## Stock et conservation de l’historique

Les nouveaux scans et imports CSV vérifient le format propre au type sélectionné.
Un code SFR ne peut donc pas créer un chapelet pour un type lié au format Syma.
Les vérifications sont répétées sous verrou avant l’écriture, pour tenir compte
d’une modification ou désactivation pendant la saisie.

Désactiver un format bloque les nouvelles créations de stock correspondantes ;
les livraisons de chapelets déjà enregistrés restent possibles. Les anciens types
non rattachés conservent leur validation historique par les formats actifs.

La suppression d’un format lié à un type ou déjà utilisé par des chapelets est
désactivée dans la liste, avec le motif au survol et au clavier. Le serveur refuse
aussi une soumission directe, et une clé étrangère protège les liaisons en base.
La désactivation reste disponible. Les réponses de suppression AJAX distinguent
succès, refus métier et expiration du jeton CSRF.

## Migration

`DoctrineMigrations\Version20261108220000` ajoute une relation nullable à
`chapelet_code_format`, avec un index et une suppression protégée par `RESTRICT`.

Le rattachement des données existantes reste prudent :

- Correspondance de nom après suppression des espaces externes et comparaison
  sans distinction de casse, à condition que les codes de stock correspondent.
- Si l’ancien opérateur est vide, déduction depuis les chapelets uniquement lorsqu’un
  seul format correspond à tous leurs codes.
- Aucune sélection automatique en présence de plusieurs candidats ou d’une contradiction.
  Le texte historique et tous les chapelets restent conservés.
- Aucun changement des quantités, prix, quotas ou documents existants.

La migration est appliquée à **symboostbdd sur MySQL local**. La production n’a pas
été modifiée. Déployer les sources et migrations, puis lancer le processus habituel :

```sh
php bin/console doctrine:migrations:migrate --no-interaction --env=prod
php bin/console cache:clear --env=prod
php bin/console asset-map:compile --env=prod
```

## Validation

- Suite PHP : **378 cas**, dont 373 réussis sur SQLite en mémoire et 5 cas MySQL
  exécutés et réussis séparément ; 2 656 assertions SQLite et 42 assertions MySQL.
- JavaScript : **70 tests réussis**.
- 208 vues Twig, conteneur Symfony et associations Doctrine valides.
- Migration vérifiée : noms homonymes, noms inconnus, stocks contradictoires,
  déduction non ambiguë, conservation des conditionnements et protection des références.
- Tests des choix absents, libres, inconnus ou inactifs ; renommage ; annulation des
  modifications invalides ; refus de suppression ; contrôles du scan et du CSV ;
  conservation des livraisons sur un format désactivé.
- Vérification visuelle du formulaire sur une base de démonstration indépendante.

Les tests utilisent des bases isolées et une messagerie désactivée. Les bases
temporaires MySQL sont supprimées après exécution ; aucune donnée de production
n’a été utilisée ou modifiée.
