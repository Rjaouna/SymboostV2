# Audit de performance Symboost

Date : 2026-10-02

## Objectif et perimetre

Cet audit couvre le chargement des pages Symfony, les appels AJAX, les tableaux de bord, Doctrine, les assets et la navigation. Les regles metier, les droits et le rendu visuel des graphiques existants ne sont pas modifies.

## Correctifs appliques

### Navigation et perception de vitesse

- Mise a jour du 2026-11-10 : le voile global floute, son animation et son controleur Stimulus sont retires. La barre de progression native de Turbo, deja presente, suffit a signaler une navigation lente et apparait apres 500 ms. Ce delai ne retarde ni la requete ni le rendu ; les navigations rapides n'affichent aucun indicateur global.
- La page reste lisible pendant la requete. Turbo gere l'etat `aria-busy` et le cycle de vie de la barre ; sa transition respecte `prefers-reduced-motion`. Le retour accessible en cas d'erreur reseau est conserve dans l'initialiseur global des messages AJAX.
- Les initialiseurs JavaScript globaux sont maintenant relances sur `turbo:load` et proteges contre les doubles ecouteurs. Les messages flash, boutons de soumission et retours AJAX ne sont donc plus enregistres plusieurs fois lors de la navigation interne.

Fichiers : `assets/bootstrap.js`, `assets/app.js`, `assets/styles/app.css`, `templates/base.html.twig`. Suppressions : `assets/controllers/loading_controller.js`, `templates/components/_page_loader.html.twig`.

### Requetes de tableau de bord

Les anciennes routes de statistiques chargeaient des collections completes puis calculaient les totaux en PHP. Elles sont conservees pour compatibilite, mais le tableau de bord utilise maintenant des endpoints agreges dedies :

- `GET /api/dashboard/commandes` retourne les commandes groupees par statut.
- `GET /api/dashboard/quotas` retourne les revendeurs groupes par quota.
- `GET /api/users/count/no-code-client` calcule directement le nombre de revendeurs en attente d'un code client.

Ces trois besoins passent d'une hydratation de toutes les entites concernees a une requete de comptage ou d'agregation. Le volume transfere et la memoire PHP restent donc stables lorsque le nombre de comptes et commandes augmente.

Fichiers : `src/Repository/CommandeRepository.php`, `src/Repository/UserRepository.php`, `src/Controller/api/CommandInformationController.php`, `src/Controller/api/UserInformations.php`, `assets/controllers/dashboard_charts_controller.js`.

### Polling et appels AJAX

- Le tableau de bord revendeur n'effectue plus un premier appel AJAX redondant : les valeurs rendues par Symfony sont affichables immediatement.
- Les actualisations periodiques des tableaux de bord sont suspendues dans les onglets masques et reprennent au retour au premier plan.
- Les temporisations et ecouteurs sont detruits lorsque le controleur Stimulus est deconnecte.

Fichiers : `assets/controllers/reseller_dashboard_controller.js`, `assets/controllers/dashboard_charts_controller.js`.

## Mesures et verification

Le profiler en environnement de developpement avait observe, avant cette passe, environ 821 ms, 5 requetes Doctrine et 28 Mio sur le dashboard revendeur. Cette mesure inclut le mode `dev` et Xdebug : elle est indicative et ne constitue pas une metrique de production.

Les gains exacts en millisecondes doivent etre mesures sur les donnees et l'infrastructure de production. Le gain structurel est toutefois etabli : les widgets convertis n'hydratent plus des listes completes pour produire de simples compteurs.

Verifications executees apres les modifications :

- syntaxe PHP sur les controleurs et repositories modifies ;
- syntaxe JavaScript sur les modules modifies ;
- `php bin/console lint:twig templates` : 167 templates valides ;
- `php bin/phpunit` : 68 tests, 276 assertions, succes ;
- `git diff --check` : aucune erreur de whitespace.

## Constats restants et priorites

### Priorite haute : dependances frontales distantes

`templates/base.html.twig` charge actuellement Axios, Chart.js, jQuery et DataTables depuis des CDN sur toutes les pages authentifiees. Plusieurs ecrans historiques utilisent encore Axios en JavaScript inline. Cette pratique ajoute des connexions reseau, peut bloquer les fonctions sans connexion externe et charge des bibliotheques inutiles sur de nombreuses pages.

Action recommandee : migrer progressivement les scripts inline vers des controleurs Stimulus, ajouter les dependances necessaires au pipeline local, puis charger DataTables et Chart.js seulement sur les ecrans concernes. Cette migration doit etre faite ecran par ecran afin de ne pas casser les parcours existants.

### Priorite haute : listes a gros volume

Les DataTables actuelles sont principalement alimentees cote navigateur. Cela reste ergonomique pour des centaines de lignes, mais les listes de commandes, factures, cartes SIM ou clients doivent passer en pagination, tri et recherche cote serveur avant de monter a plusieurs milliers de lignes.

Action recommandee : introduire des requetes de projection paginees et des index verifies par `EXPLAIN` sur les filtres reels : statut/date de commande, client, revendeur, type de carte, code de chapelet et numero de facture. Aucun index speculatif n'est ajoute dans cette passe.

### Priorite moyenne : donnees cartographiques et legacy

Certaines pages de gestion chargent encore des ensembles complets (`findAll`) afin de dessiner une carte ou de construire une liste. Les ventes/scans historiques comportent aussi des rafraichissements courts. Ce comportement doit etre remplace, selon le besoin, par une borne geographique, une pagination, une recherche ciblee ou un rafraichissement adaptatif qui s'arrete hors ecran.

### Priorite moyenne : assets et images

La feuille `assets/styles/app.css` contient des regles historiques et des styles DataTables repetes. Les images decoratives doivent recevoir des dimensions explicites et `loading="lazy"` lorsqu'elles ne participent pas au premier ecran. Une passe de nettoyage CSS et de compression d'images est recommandee apres migration des dependances distantes, avec controle visuel desktop et mobile.

## Regles de suivi

Les exigences de chargement, Turbo, AJAX, Doctrine, assets et images ont ete ajoutees au `PROJECT_CONTRACT.md`. Toute nouvelle fonctionnalite doit respecter ce contrat et les pages sensibles doivent etre verifiees avec le profiler Symfony avant mise en production.
