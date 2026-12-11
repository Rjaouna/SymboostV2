# Navigation entre les fiches

Les noms et références associés à une fiche connue deviennent des liens : types de cartes, cartes SIM, clients, commandes, factures, quotas et tournées. Les compteurs du stock gardent leur accès aux listes filtrées. Le nom d'un type ouvre sa fiche descriptive.

La macro `components/_entity_links.html.twig` utilise `EntityNavigationExtension` pour générer la route et son indication au survol. Elle échappe le libellé et donne au lien un nom accessible. Un identifiant absent ou invalide laisse un texte simple. Une ancienne ligne de facture qui ne conserve que le nom du type reste donc du texte ; aucune association n'est inventée par comparaison de noms.

Les liens sont affichés selon le rôle et le propriétaire transmis depuis l'objet affiché. Les revendeurs conservent les routes de leurs propres commandes et factures, les commerciaux leurs tournées. Les contrôles d'accès des destinations restent appliqués côté serveur. Le générateur ne fait aucune requête en base ; les projections du stock et des ventes transportent l'identifiant déjà disponible dans leur requête.

L'ouverture utilise la fiche AJAX existante. Lorsqu'une deuxième fiche est ouverte, le bouton « Retour » permet de revenir à la précédente et de restaurer son défilement. Ce retour relit la fiche par GET et ne rejoue jamais un enregistrement. Les protections contre la sortie d'un formulaire modifié et pendant un enregistrement restent actives. Une erreur réseau conserve l'historique pour réessayer ou revenir en arrière.

Validation : tests des routes et droits sur SQLite isolée, tests JavaScript de l'historique et des liens créés après un scan, et contrôle visuel des parcours stock → type → quota et commande → client. Aucun changement de schéma ni de règle de vente ou de paiement.
