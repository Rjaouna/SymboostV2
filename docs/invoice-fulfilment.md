# Suivi administratif des factures

Les colonnes **Cartes pointées** et **Cartes livrées** sont rendues uniquement dans
la liste administrateur des factures. Le tableau revendeur conserve ses colonnes
et ne reçoit pas ces données. La page de confirmation de livraison exige le rôle
administrateur et un jeton CSRF valide.

## Rattachement et compteurs

`InvoiceOrderLink` relie une facture positive FAC à chacune de ses commandes.
La quantité facturée est figée au rattachement. Le pointage est lu depuis les
commandes, sans modifier les prix, les montants, le paiement ou les lignes de facture.
Les compteurs de toute la liste nécessitent deux requêtes SQL de projection.

Les nouvelles factures de commandes payées, gratuites ou mensuelles reçoivent ce
rattachement via `InvoiceService`. Les avoirs AVV n'ont pas ces compteurs.
La migration `Version20261111140000` récupère seulement les associations explicites
de paiements déjà confirmés dans `order_checkout`. Elle ne déduit pas les commandes
des anciennes factures mensuelles depuis leur client, leurs dates ou leurs montants.

Une ancienne facture sans rattachement fiable affiche **Non renseigné**.
Une commande déjà pointée ne prouve pas une livraison : son historique reste
**À confirmer** si aucune livraison n'a été enregistrée. Un ancien statut `livree`
est repris comme livré, sans inventer l'identité ou la date d'une confirmation.

## Confirmation de livraison

L'icône camion ouvre une fiche commune en plein écran. L'administrateur renseigne
le **total cumulé** des cartes physiquement remises pour chaque commande et coche
la confirmation explicite. Les quantités peuvent progresser jusqu'au nombre de
cartes pointées. Une répétition du même formulaire n'ajoute pas deux fois la quantité.

Le serveur verrouille la facture, ses rattachements et ses commandes pendant la
confirmation. Il refuse une régression, une quantité supérieure au pointage, une
commande annulée, un changement de client ou de quantité et une sélection incomplète.
Une livraison complète passe la commande au statut `livree`. Le suivi conserve la
date et l'identifiant de l'administrateur ayant effectué la dernière confirmation ;
il ne constitue pas un journal de chaque remise ni un suivi par carte individuelle.

## Dossier de commande

La fiche affiche une synthèse commandées/pointées/restantes, une progression,
les articles, le client, les dates et un montant distinct. Le paiement et le lien
vers une facture sont affichés seulement lorsqu'un rattachement explicite existe.
Le bouton de pointage conserve une sélection limitée à cette commande.
Les nouveaux styles sont dans `assets/styles/order_detail.css`, importés dans
l'entrée applicative. Après ajout d'assets, régénérer le cache de développement
du serveur réellement utilisé si son graphe AssetMapper est ancien.

## Vérifications locales

- Suite PHP complète : 450 cas, 445 réussis, 5 tests de concurrence MySQL non
  exécutés sur SQLite ; 3 071 assertions. Relations Doctrine valides et sept vues
  Twig contrôlées sans erreur de syntaxe.
- Cinq tests fonctionnels couvrent l'accès admin/client, le pointage partiel,
  la livraison cumulative, les répétitions, les limites, le CSRF, les montants
  inchangés, l'historique inconnu et les deux requêtes de projection.
- Un test de migration vérifie la reprise des seuls paiements confirmés,
  l'absence d'inférence pour les factures historiques et les états inconnus.
- La nouvelle fiche de commande a été observée dans Chrome sur le serveur HTTPS
  local. Le contrôle visuel final de la liste des factures n'a pas pu être terminé :
  le contrôle du navigateur a été interrompu par son mécanisme de vérification d'URL.
- Aucune confirmation de livraison ni remise à zéro n'a été soumise sur les données
  de l'utilisateur pendant ces contrôles.

## Remise à zéro et paiements de test

Le vidage reste bloqué tant qu'un paiement est localement en attente ou qu'un
paiement réel existe. Le 11 novembre, une session Stripe de test de 504 EUR était
déjà expirée chez Stripe mais encore `pending` localement. L'exécution de
`php bin/console app:stripe:reconcile --env=dev` a synchronisé son expiration.
Le contrôle suivant indiquait zéro paiement en attente et zéro paiement réel.
La base n'a pas été vidée par cette commande.
