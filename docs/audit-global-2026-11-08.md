# Audit de cohérence de Symboost — 8 novembre 2026

## Périmètre et méthode

Audit de l’application Symfony active : commandes, préparation et stocks, imports,
types de SIM et conditionnements, quotas, bonus, cadeaux, ventes terrain/comptoir,
tournées, comptes et droits, facturation, vues et transports AJAX, configuration et
dépendances. Lecture des contrôleurs et services, recherche des anciens calculs et
points d’écriture, tests métier, tests HTTP et tests de concurrence sur MySQL.

Les outils autonomes `SupportApp/` et `SupportVersionJSPHP/` ont leurs propres bases
et ne font pas partie de l’application Symfony ; leurs données n’ont pas été ouvertes
ni modifiées. Aucun déploiement, vidage ou changement de données commerciales n’a
été exécuté sur le site de production.

## Corrections apportées

| Domaine | Incohérence confirmée | Correction |
| --- | --- | --- |
| Facturation | Deux générations concurrentes pouvaient reprendre les mêmes commandes. | Verrou du compte et des commandes ; document, statut facturé et avoirs de bonus enregistrés dans une transaction par client. |
| Facturation | Les lignes des anciennes commandes utilisaient le prix actuel du catalogue, alors que le total conservait le montant enregistré. | Lignes fondées sur le montant enregistré, avec égalité entre leur somme et le montant HT du document. Le régime historique de TVA est conservé en attendant confirmation. |
| Facturation | Un ancien générateur pouvait créer des documents incomplets avec un autre calcul. | Le point d’entrée historique délègue au même service transactionnel. |
| Stock | Les ventes pouvaient réserver simultanément le même chapelet. | Verrouillage compte, type, chapelet et cartes ; contrôle du nombre de SIM et de leurs propriétaires ; annulation de toutes les écritures en cas d’échec. |
| Stock | Une préparation par cartes ou automatique ne marquait pas toujours le chapelet comme réservé. | Le chapelet est réservé quand toutes ses cartes sont attribuées ; ordre de verrouillage cohérent avant d’attribuer les cartes. |
| Stock | Le formulaire manuel et le générateur de séries créaient des SIM sans le chapelet obligatoire. | Sélection du chapelet, vérification du type et de la capacité, création atomique, protection des cartes déjà attribuées ou importées. |
| Stock | Le générateur pouvait accepter une plage disproportionnée ou produire des numéros invalides. | Plage bornée, numéros distincts de 19 chiffres, capacité du chapelet vérifiée. |
| Stock | Supprimer une SIM rattachée pouvait provoquer une erreur SQL ou casser son historique. | Refus explicite avec message et réponse de conflit. |
| Stock | Le filtre disponible/réservé était ignoré sans préfixe. | Le même filtre est appliqué avec ou sans préfixe. |
| Relations Doctrine | Supprimer une consommation pouvait supprimer son compte ; supprimer une ligne pouvait supprimer la SIM. | Retrait des cascades de suppression vers les entités référencées ; tests de conservation des comptes et du stock. |
| Cadeaux terrain | Seul le code historique `carteoffert` était reconnu. | Tous les types marqués « Réservé aux cadeaux » avec un quota offert sont pris en compte, indépendamment du code. |
| Cadeaux terrain | Le récapitulatif supposait un seul type et un seul format. | Détail par type, conversion propre à chaque format, sommes pondérées de SIM et de chapelets. |
| Tournées | Un premier chapelet offert pouvait détacher le client avant la fin des remises prévues. | Détachement automatique seulement après consommation de tous les quotas offerts configurés ; conservation des actions explicites de livraison. |
| Notifications | Une notification de livraison pouvait partir avant la validation de la vente. | Préparation pendant la transaction, envoi après validation ; un échec de notification ne fait pas perdre la vente. |
| Tarifs | Un prix `2,47` pouvait être mal interprété dans les anciens calculs PHP. | Lecture commune en centimes, virgule normalisée et montants enregistrés avec deux décimales. |
| Tarifs | Des paliers vides, négatifs ou sans seuil valide pouvaient être enregistrés ou provoquer une erreur. | Validation serveur et réponse 422, transfert des valeurs après validation et refus des anciens paliers invalides lors du scan. |
| Bonus | Une attribution pouvait écraser une modification concurrente du solde. | Verrou du compte ; bonus et solde enregistrés ensemble ; calcul en centimes et notification après enregistrement. |
| Bonus | Le formulaire autorisait un motif de 255 caractères, mais MySQL n’en acceptait que 50. | Colonne élargie à 255 sans perte. |
| Bonus | Un reset mensuel effaçait aussi les soldes négatifs représentant des chapelets supplémentaires achetés. | Conservation des droits supplémentaires et des montants d’avoirs en attente. |
| Notifications | Le courriel de reset pointait vers `yourapp.com`. | URL générée par le routeur de l’application ; configurer son contexte public pour les commandes exécutées sans requête HTTP. |
| Comptes / QR | Télécharger un QR code remplaçait la ville du client par `fr`. | Téléchargement sans modification des coordonnées. |
| Accès | Un commercial pouvait générer le QR d’un client hors de ses affectations. | Même contrôle de périmètre que pour la livraison. |
| Formulaires | Des créations de stock n’avaient pas de jeton CSRF ; une préparation pouvait être déclenchée par GET. | Jetons dans les interfaces et le transport AJAX ; préparation exclusivement en POST. |
| Routes historiques | La génération d’avoirs et le test de courriel écrivaient par GET. | POST et CSRF obligatoires ; test envoyé à l’administrateur connecté et erreurs SMTP non exposées. |
| Affichage | Les messages flash interprétaient du HTML, y compris dans certains messages contenant des données saisies. | Échappement Twig conservé ; test de non-interprétation HTML. |
| API | Un JSON de bonus mal formé produisait une erreur serveur. | Réponse 400 distincte des erreurs de validation métier. |
| Géolocalisation | Des valeurs non numériques devenaient des coordonnées zéro. | Validation numérique et géographique stricte ; aucune écriture si les coordonnées sont invalides. |
| Commandes | Le filtre technique par type ne couvrait pas les lignes des commandes groupées. | Recherche dans le type historique ou les lignes, sans compter plusieurs fois une commande. |

## Dépendances

L’audit initial du verrou Composer remontait **64 avis sur 22 paquets**. Les
versions corrigées sont désormais verrouillées : Symfony 7.4, Twig, Dompdf,
PHPUnit et leurs dépendances. La contrainte de plateforme reste PHP 8.2, pour ne pas
résoudre les dépendances uniquement en fonction du PHP 8.4 du poste local.

Le composant Doctrine qui dépendait du cache abandonné a été actualisé. La génération
de QR utilise l’API actuelle du composant compatible PHP 8.2 et ne provoque plus les
dépréciations des anciens composants sur PHP 8.4. La protection CSRF par session
existante est conservée.

Références primaires : [Symfony 7.4](https://symfony.com/releases/7.4),
[documentation QR v6](https://github.com/endroid/qr-code/blob/6.0.0/README.md),
[avis Dompdf](https://github.com/dompdf/dompdf/security/advisories/GHSA-j8qw-6jw8-r297).
Les résultats finaux du scanner sont consignés avec les contrôles ci-dessous.

## Règle métier à confirmer et suite de l’audit

1. **Prix HT ou TTC des anciens parcours terrain/comptoir.** Les commandes revendeur
   utilisent des prix TTC ; les parcours historiques et leur facturation traitent
   encore certains montants comme HT. Il faut confirmer si le catalogue doit être
   TTC sur tous ces parcours, en conservant l’exception HT + TVA des cadeaux surprises.
   Le champ HT constant de l’ancien comptoir doit être normalisé dans ce même correctif.
   Aucune réinterprétation rétroactive des documents émis n’est faite pendant cet audit.

La règle des bonus a ensuite été confirmée : une attribution peut être annulée
uniquement avant toute utilisation, même partielle, et son montant doit alors être
retiré du solde du revendeur. Cette règle est implémentée avec conservation de
l’historique et contrôle de concurrence. Les anciens bonus dont la consommation
individuelle n’est pas connue ne sont pas déclarés annulables à partir du seul solde.
Voir le [compte rendu bonus et tarifs de tournée](bonus-et-tarifs-tournees.md), qui
consigne aussi les résultats de validation de cette intervention complémentaire.

La distinction HT/TTC ci-dessus reste à confirmer ; cette intervention ne la modifie pas.

## Schéma et historique

La migration `Version20261108200000` élargit uniquement le motif des bonus. Elle est
appliquée à la base MySQL locale `symboostbdd`. La migration des conditionnements
`Version20261108170000`, appliquée lors de l’intervention précédente, reste nécessaire
sur les autres environnements.

Les définitions ORM sont valides. Le comparatif complet du schéma local conserve
des écarts antérieurs concernant notamment les tables de séquences hors ORM, des
index nommés différemment et des valeurs par défaut/commentaires de colonnes.
Ne pas utiliser `doctrine:schema:update --force` comme réparation générale : le SQL
de comparaison propose notamment de supprimer les tables de séquences. Aucun de
ces écarts n’a été traité par une suppression ou une réécriture des données métier.

## Validation finale

| Contrôle | Résultat |
| --- | --- |
| Suite PHP complète | 336 cas : 333 réussis sur SQLite en mémoire, 3 tests MySQL ignorés dans cette exécution ; 2 424 assertions, aucun échec. |
| Concurrence MySQL | Les 3 cas ci-dessus exécutés séparément et réussis ; 30 assertions. Réservation concurrente, génération concurrente de factures, gains concurrents et double réclamation. |
| JavaScript | 68 tests réussis. |
| Pages administratives | 23 pages contrôlées en HTTP, sans changement du nombre de commandes, factures ou cartes par leur lecture. |
| Accès | Refus des écrans et données administratives pour le revendeur ; vérification des affectations commerciales. |
| Vues | 207 vues Twig valides. |
| Configuration | YAML, conteneur de production et associations Doctrine valides. |
| Ressources | Compilation de production réussie : 84 ressources ; fichiers temporaires nettoyés pour conserver le fonctionnement du serveur de développement. |
| Dépendances | `composer validate --strict` réussi ; audit final : aucun avis, aucun paquet abandonné. |
| Modifications | `git diff --check` sans anomalie. |

Les bases de concurrence sont créées sous des noms aléatoires `symboost_audit_test_*`
ou `symboost_gifts_test_*`, sur le serveur MySQL local uniquement, puis supprimées
par les tests. Elles sont distinctes de `symboostbdd`. Les tests HTTP et métier
utilisent SQLite en mémoire ; la messagerie est désactivée pendant ces tests.

L’audit ne prétend pas certifier toutes les configurations possibles ni réparer
automatiquement les données historiques sans connaître leur signification métier.
La vérification d’interface est assurée ici par les tests HTTP et JavaScript ; aucun
nouveau contrôle visuel mobile n’a été effectué pendant cette intervention.

## Déploiement

Les changements sont locaux. Déployer les sources et **composer.lock ensemble**,
installer les versions verrouillées, puis appliquer les migrations et reconstruire
le cache et les ressources. Sous l’environnement de production configuré :

```sh
APP_ENV=prod APP_DEBUG=0 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
php bin/console doctrine:migrations:migrate --env=prod --no-interaction
php bin/console cache:clear --env=prod
php bin/console asset-map:compile --env=prod
```

Contrôler les autres migrations en attente et disposer de la sauvegarde habituelle
avant déploiement. Cet audit et les tests locaux ne remplacent pas un contrôle de
l’environnement d’hébergement, de sa configuration SMTP et de ses données historiques.
