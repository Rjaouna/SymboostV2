# Audit AJAX et tableaux

Date : 1 octobre 2026.

## Actions sans changement d'ecran

Les actions suivantes sont gerees en AJAX et donnent un retour immediat sans rechargement :

- activation et desactivation des comptes revendeurs ;
- validation des inscriptions en attente ;
- suppression des bonus, quotas, types de SIM, limitations, SIM, cartes en attente, commandes et utilisateurs depuis une liste ;
- validation du paiement d'une facture ;
- scanner et alimentation du stock SIM, ainsi que la geolocalisation deja asynchrones.

Chaque endpoint AJAX verifie les droits, le CSRF et les regles metier cote serveur. Les formulaires concernes conservent un comportement HTML de repli lorsque JavaScript est desactive.

Les creations, editions, inscription, connexion, telechargements et actions globales (imports, migrations, reinitialisation de base, cloture de tournee) restent des parcours classiques : ils changent de contexte, peuvent etre destructifs ou demandent une confirmation explicite.

## Tableaux

Tous les tableaux metier portant la classe `table` sont pris en charge par le composant commun `sb-data-table` : recherche, tri, pagination, textes francais, etat vide et 10/25/50/100 lignes. Il est initialise automatiquement sur les listes d'administration, stocks, commandes, factures, quotas, bonus, utilisateurs et zones.

Le module DataTables Responsive replie les colonnes secondaires sur mobile. Si son chargement est indisponible, le tableau conserve son rendu HTML natif et sa mise en page responsive existante, sans casser les donnees ni les actions.

Les tableaux de mails, PDF, apercus et mise en page sont exclus car ils ne sont pas des listes de donnees interactives.
