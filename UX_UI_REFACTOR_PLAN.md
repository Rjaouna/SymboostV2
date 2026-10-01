# Plan de refonte UX/UI - SYM Boost

## Règles de livraison

Chaque lot doit :

- conserver les routes, paramètres, méthodes HTTP et noms de champs ;
- conserver les conditions `is_granted` et les actions disponibles ;
- ne modifier aucune règle métier ;
- passer le lint Twig, le lint du conteneur et les tests concernés ;
- être contrôlé à 360, 768, 1280 et 1440 pixels ;
- documenter les écarts ou dépendances bloquantes.

## Phase 1 - Design system

Statut : première tranche engagée.

- définir les tokens de couleur, typographie, espace, rayon et ombre ;
- personnaliser Bootstrap sans modifier sa distribution ;
- créer page header, empty state, badges, tables et sections de formulaire ;
- centraliser le feedback et les focus.

Critère de sortie : les pages historiques héritent déjà d'un rendu plus cohérent sans changement métier.

## Phase 2 - Layout global

Statut : première tranche engagée.

- reconstruire `base.html.twig` autour d'un shell stable ;
- supprimer les styles globaux inline ;
- ordonner les dépendances JS/CSS ;
- stabiliser footer, flashes, bannière et zone principale.

Critère de sortie : aucun débordement horizontal du shell et aucune erreur JavaScript globale.

## Phase 3 - Sidebar et header

Statut : première tranche engagée.

- grouper les liens administrateur par domaine ;
- fournir une navigation dédiée au revendeur et au commercial ;
- afficher l'état actif ;
- créer l'offcanvas mobile ;
- isoler les actions de compte et les actions sensibles.

Critère de sortie : toutes les destinations historiques restent présentes pour le rôle concerné.

## Phase 4 - Dashboards

Ordre : administrateur, revendeur, commercial.

- distinguer KPI, tâches, actions rapides et analyses ;
- stabiliser les graphiques et leurs couleurs ;
- ajouter chargement, vide et erreur ;
- réduire les rafraîchissements inutiles sans changer la donnée présentée.

Critère de sortie : l'état et la prochaine action sont compréhensibles en moins de dix secondes.

## Phase 5 - Pages listes

Ordre : utilisateurs, commandes, factures, stocks, quotas/bonus/limitations, tournées, bannières/configuration.

- appliquer le modèle de table ;
- uniformiser recherche, filtres et pagination ;
- regrouper les actions secondaires ;
- créer des empty states contextuels ;
- traiter les variantes mobiles prioritaires.

Critère de sortie : chaque liste peut être scannée et actionnée au clavier et sur mobile.

## Phase 6 - Pages détails

Ordre : utilisateur/revendeur, commande, facture, carte SIM, tournée, objets de configuration.

- résumé d'identité ;
- grille de données ;
- statuts cohérents ;
- historique ou activité lorsque la donnée existe déjà ;
- actions regroupées sans en inventer.

## Phase 7 - Formulaires

Ordre : utilisateur, commande, quotas/bonus, stock, tournée/zone, configuration.

- découper les formulaires longs en sections ;
- rendre labels, aide, requis et erreurs cohérents ;
- conserver les noms et structures de soumission ;
- ajouter état occupé au bouton de validation.

## Phase 8 - Modales et feedback

- standardiser confirmation, succès, erreur et avertissement ;
- remplacer progressivement les `alert()` et `confirm()` lorsque le comportement peut être conservé ;
- supprimer les modales contenant de gros formulaires ;
- vérifier le focus d'ouverture et de fermeture.

## Phase 9 - Responsive

- audit visuel systématique aux quatre largeurs cibles ;
- adaptation des tables prioritaires en cartes mobiles ;
- contrôle des zones tactiles et des modales ;
- contrôle des contenus longs, libellés et traductions.

## Phase 10 - Accessibilité et finitions

- parcours clavier complet ;
- contraste et zoom 200 % ;
- titres, landmarks, labels et textes alternatifs ;
- harmonisation 403/404, connexion, inscription et mot de passe oublié ;
- suppression des derniers styles inline applicatifs ;
- vérification finale fonctionnelle par rôle.

## Checklist par page

1. Identifier l'objectif, les données, les actions et les permissions.
2. Capturer l'état avant refonte.
3. Migrer vers les composants du design system.
4. Vérifier liens, formulaires, modales, messages et état vide.
5. Vérifier clavier et responsive.
6. Lancer les contrôles Twig, routes et tests concernés.
7. Capturer l'état après refonte et noter les écarts.

## Découpage recommandé des prochains lots

| Lot | Pages | Risque |
| --- | --- | --- |
| A | Socle, navigation, dashboards, utilisateurs | Moyen, fort impact transversal |
| B | Commandes et lignes de commande | Élevé, parcours métier central |
| C | Factures et PDF | Élevé, documents et statuts |
| D | Stock, cartes SIM, scan et imports | Élevé, interactions asynchrones |
| E | Quotas, bonus et limitations | Moyen |
| F | Tournées, zones et carte | Élevé, mobile terrain |
| G | Authentification, profil, erreurs et paramètres | Faible à moyen |
| H | Responsive et accessibilité finale | Transversal |
