# Audit AJAX et tableaux

Mise a jour : 15 octobre 2026. Implementation : `codex/ajax-application`.

## Actions sans changement d'ecran

Les actions suivantes sont gerees en AJAX et donnent un retour immediat sans rechargement :

- activation et desactivation des comptes revendeurs ;
- validation des inscriptions en attente ;
- suppression des bonus, quotas, types de SIM, limitations, SIM, cartes en attente, commandes et utilisateurs depuis une liste ;
- validation du paiement d'une facture ;
- scanner et alimentation du stock SIM, ainsi que la geolocalisation deja asynchrones.

Chaque endpoint AJAX verifie les droits, le CSRF et les regles metier cote serveur. Les formulaires concernes conservent un comportement HTML de repli lorsque JavaScript est desactive.

Les creations, editions et consultations CRUD utilisent maintenant une modale commune en plein ecran chargee depuis les routes HTML existantes. Les formulaires sont soumis en AJAX, avec affichage des erreurs serveur et actualisation de la liste d'origine. Les navigations internes utilisent Turbo ; les listes de commandes revendeur et l'historique des cadeaux utilisent des Turbo Frames. La connexion et les formulaires publics utilisent egalement le transport HTML asynchrone.

Les workflows specialises (scan, import, publication, paiement, reinitialisation, campagne de cadeaux) restent geres par leurs controleurs AJAX. Les telechargements de PDF et de codes ne quittent pas l'ecran. Les actions sensibles conservent leurs confirmations. Les remises a zero des consommations et la mise a jour globale des coordonnees exigent maintenant POST et CSRF ; une ouverture GET affiche seulement une confirmation.

Le detail du perimetre, des validations et des limites figure dans [AJAX_IMPLEMENTATION.md](AJAX_IMPLEMENTATION.md).

## Tableaux

Tous les tableaux metier portant la classe `table` sont pris en charge par le composant commun `sb-data-table` : recherche, tri, pagination, textes francais, etat vide et 10/25/50/100 lignes. Il est initialise automatiquement sur les listes d'administration, stocks, commandes, factures, quotas, bonus, utilisateurs et zones.

Le module DataTables Responsive replie les colonnes secondaires sur mobile. Si son chargement est indisponible, le tableau conserve son rendu HTML natif et sa mise en page responsive existante, sans casser les donnees ni les actions.

Apres une mutation, la recherche, le tri, la taille de page et la pagination sont restaures lorsque le tableau correspondant existe encore. Les colonnes d'actions restent prioritaires sur mobile et le defilement horizontal est disponible. Les instances DataTables, infobulles et modales sont nettoyees avant remplacement pour eviter les initialisations multiples.

Les tableaux de mails, PDF, apercus et mise en page sont exclus car ils ne sont pas des listes de donnees interactives.
