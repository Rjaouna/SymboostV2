# Plan de refactoring Symboost

## Principes de conduite

La refonte doit etre incrementale. Aucun module critique ne doit etre refactorise sans avoir d'abord documente son comportement, ajoute des tests de non-regression et identifie ses dependances.

Ordre standard pour chaque phase :

1. Inventorier le comportement actuel.
2. Ajouter les tests ou verifications minimales.
3. Corriger les risques critiques.
4. Refactoriser a perimetre limite.
5. Relancer les tests.
6. Documenter le changement.

## Phase 1 - Audit, garde-fous et securisation urgente

Objectif : empecher les acces non autorises et les actions destructrices avant tout gros chantier.

Travaux :

- proteger toutes les routes `/api/*` selon leur usage reel ;
- supprimer ou neutraliser l'endpoint `reset-database` hors environnement de developpement ;
- remplacer la cle statique de reset par une protection environnement + role + CSRF, ou retirer la fonctionnalite ;
- ajouter des controles d'ownership sur commandes, lignes de commande, factures, PDF, tournees et QR codes ;
- externaliser les secrets presents dans `.env` ;
- remplacer les actions sensibles en GET par POST/DELETE avec CSRF lorsque l'action vient du navigateur ;
- ajouter une premiere suite de tests fonctionnels securite.

Verification :

- un anonyme ne peut acceder a aucune API metier sensible ;
- un revendeur ne peut pas consulter une facture, commande ou ligne d'un autre revendeur ;
- un commercial ne peut pas voir une tournee qui ne lui appartient pas ;
- un admin conserve les acces globaux attendus ;
- `php bin/console debug:router` reste valide ;
- les tests de securite passent.

## Phase 2 - Tests de non-regression metier

Objectif : stabiliser les workflows avant refactoring.

Travaux :

- creer fixtures de test : admin, revendeur A, revendeur B, commercial, zones, types SIM, chapelets, cartes, commandes, factures ;
- tester la creation de commande revendeur ;
- tester la validation de commande par chapelet ;
- tester vente comptoir admin ;
- tester vente terrain commercial ;
- tester generation factures FAC et AVV ;
- tester import CSV et migration pending vers production ;
- tester reset des usages ;
- tester consultation utilisateur : commandes, lignes, cartes, factures.

Verification :

- une base de test peut etre creee/reinitialisee ;
- les workflows principaux ont au moins un test heureux et un test d'erreur ;
- les bugs trouves sont documentes.

## Phase 3 - Modele comptes, roles et permissions

Objectif : clarifier admin, revendeur, commercial et preparer l'ajout de futurs profils.

Travaux :

- definir un enum ou des constantes `UserProfile` : admin, revendeur, commercial ;
- definir une source de verite : roles Symfony pour securite, profil metier pour affichage/workflow ;
- auditer `User::type`, `User::isCommercial`, `User::activeRole` et `Commercial` ;
- choisir une strategie pour `Commercial` : fusion dans `User` ou relation explicite `CommercialProfile -> User` ;
- creer des voters : `UserVoter`, `CommandeVoter`, `FactureVoter`, `TourneeVoter`, `CarteSimVoter` ;
- remplacer les conditions dispersees par `isGranted()`.

Verification :

- l'ownership est lisible dans le code ;
- les tests d'acces admin/revendeur/commercial passent ;
- aucun chemin historique n'est perdu.

## Phase 4 - Services metier et controleurs fins

Objectif : sortir la logique metier lourde des controleurs.

Services cibles :

- `CommandeCreationService` ;
- `ChapeletReservationService` ;
- `VenteComptoirService` ;
- `VenteTerrainService` ;
- `FacturationService` ;
- `UsageResetService` ;
- `CarteSimImportService` consolide ;
- `TourneeService` ;
- `QRCodeAccessService` ou voter dedie.

Travaux :

- extraire un workflow a la fois ;
- garder les routes et templates stables ;
- injecter les services dans les controleurs ;
- reduire les controleurs a requete, autorisation, delegation, reponse ;
- ajouter des tests unitaires de services pour les calculs critiques.

Verification :

- aucune regression sur routes et templates ;
- complexite controleur reduite ;
- tests fonctionnels et unitaires passent.

## Phase 5 - Statuts, types et regles metier

Objectif : rendre les regles metier explicites.

Travaux :

- creer des enums PHP pour :
  - statut commande ;
  - statut facture ;
  - type facture ;
  - canal de vente ;
  - statut tournee ;
  - type de profil utilisateur ;
- remplacer progressivement les chaines magiques ;
- centraliser les transitions de statut commande ;
- centraliser les calculs de prix et limitations ;
- documenter les regles de bonus et quotas.

Verification :

- les statuts invalides ne peuvent plus etre introduits par formulaire ou service ;
- les transitions sensibles sont testees ;
- les templates affichent des labels homogenes.

## Phase 6 - Base de donnees et migrations propres

Objectif : rendre le schema plus robuste sans perdre de donnees.

Travaux :

- ajouter les index et contraintes utiles ;
- evaluer l'unicite reelle des serial numbers ;
- migrer les montants vers des types decimaux adaptes ;
- remplacer progressivement `soldBy` texte par relation vers `User` commercial ;
- clarifier `Commande::simType` texte vs relation `TypeSim` ;
- clarifier `Commande::code_client` texte vs relation `User` ;
- revoir les cascades dangereuses, notamment `Usage -> User` ;
- ajouter migrations non destructrices et scripts de backfill si necessaire.

Verification :

- `doctrine:schema:validate` passe ;
- les migrations sont rejouables sur base de test ;
- aucune donnee historique utile n'est supprimee.

## Phase 7 - Facturation, PDF et traitements planifies

Objectif : fiabiliser les traitements financiers et periodiques.

Travaux :

- rendre la generation de factures idempotente ;
- remplacer les routes GET de generation par commandes console ou actions POST admin ;
- corriger ou supprimer le service de facturation inutilise qui reference une methode absente ;
- securiser les PDF par voter ;
- supprimer les dependances distantes dans la generation PDF ;
- corriger `ResetUserPropertiesCommand` ;
- sortir les emails de `preUpdate` Doctrine vers un service/evenement applicatif.

Verification :

- generation FAC/AVV testee ;
- commandes deja facturees non refacturees ;
- PDFs accessibles uniquement par proprietaire ou admin ;
- reset mensuel executable en console.

## Phase 8 - Performance et requetes

Objectif : rendre l'application plus stable avec un volume de donnees reel.

Travaux :

- paginer les listes principales ;
- remplacer les `findAll()` front/API par requetes ciblees ;
- creer des query services pour dashboards ;
- reduire le polling navigateur ;
- traiter geocodage/import/migration en commande ou message asynchrone ;
- optimiser les jointures commandes/cartes/factures.

Verification :

- pages admin principales restent rapides ;
- les dashboards utilisent des requetes agregees ;
- absence de N+1 evident sur listes critiques.

## Phase 9 - Interface professionnelle et design system

Objectif : presenter un produit credible devant une entreprise.

Travaux :

- definir un layout application sobre et coherent ;
- harmoniser navigation admin, revendeur, commercial ;
- creer composants Twig reutilisables : page header, action bar, table, badge, empty state, flash, modal confirmation ;
- uniformiser boutons, couleurs, icones, tableaux, formulaires ;
- nettoyer JavaScript inline et centraliser les modules front ;
- ameliorer responsive mobile ;
- revoir textes UI, fautes et messages d'erreur.

Verification :

- les pages critiques sont coherentes visuellement ;
- aucune action metier n'est perdue ;
- les workflows principaux sont utilisables sur desktop et mobile.

## Phase 10 - Documentation et preparation demo

Objectif : rendre le projet transmissible et presentable.

Travaux :

- creer ou completer `README.md` ;
- creer `ARCHITECTURE.md` ;
- tenir a jour `FINAL_REVIEW.md` en fin de refonte ;
- documenter installation, configuration, migrations, tests, roles, commandes utiles ;
- ajouter une checklist demo : comptes, scenarios, donnees de demonstration, limites connues.

Verification :

- un developpeur Symfony peut installer et lancer le projet ;
- les roles et workflows sont compréhensibles ;
- les tests et commandes de validation sont documentes.

## Ordre recommande des premiers commits

1. Documentation initiale : contrat, audit, plan.
2. Tests securite minimaux pour API publiques et IDOR critiques.
3. Protection des API et reset database.
4. Voters sur factures, commandes et tournees.
5. Extraction du service de reservation de chapelet.
6. Extraction du service de vente comptoir/terrain.
7. Facturation idempotente et securisee.
8. Clarification progressive des comptes commerciaux.

