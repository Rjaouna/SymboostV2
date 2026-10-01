# Audit initial du projet Symboost

Date d'audit : 2026-09-30

## Synthese

Symboost est une application Symfony 7 / PHP 8.2 de gestion de cartes SIM, commandes, revendeurs, commerciaux, quotas, stocks, ventes, factures et tournees. Le produit couvre deja un perimetre metier reel, mais plusieurs zones critiques sont encore proches d'un prototype : autorisations non centralisees, API exposees, logique metier dans les controleurs, statuts sous forme de chaines, absence de tests, secrets dans `.env`, et modelisation ambigue des comptes.

La priorite n'est pas de refaire l'application visuellement tout de suite. La premiere urgence est de securiser les acces, poser des tests de non-regression, clarifier les roles admin/revendeur/commercial, puis seulement refactoriser les workflows metier.

## Premiere tranche appliquee apres audit

Une premiere securisation ciblee a ete appliquee apres cet etat des lieux :

- protection par role des API utilisateurs, commandes, statistiques et validation par chapelet ;
- protection admin et limitation dev/test de la route de reset base ;
- controle d'ownership sur les lignes de commande utilisateur, details facture client, PDF facture, QR code et tournees ;
- retablissement d'acces utilisateur pour les factures client avec verification du proprietaire ;
- reduction du chargement global des bannieres sur les API et requetes non-GET ;
- ajout d'un premier test fonctionnel anonyme sur les endpoints sensibles.

Les constats ci-dessous restent utiles comme photographie initiale et comme backlog de securisation/refactoring. Les points deja corriges devront etre coches ou requalifies lors du prochain passage d'audit.

## Architecture actuelle

Le projet suit une structure Symfony classique :

- `src/Controller` contient les controleurs web, API, espace utilisateur et management ;
- `src/Entity` contient les entites Doctrine ;
- `src/Repository` contient peu de requetes specialisees ;
- `src/Form` contient les formulaires Symfony ;
- `src/Service` contient quelques services metier ou techniques ;
- `templates` contient les pages Twig et beaucoup de fragments UI ;
- `public/assets` contient CSS, JS, images et fichiers statiques ;
- `migrations` contient une migration principale de schema ;
- `tests` ne contient aujourd'hui que `bootstrap.php`.

Les controleurs portent encore une grande partie de la logique metier : creation de commandes, vente comptoir, scan de chapelets, calculs tarifaires, facturation, livraison et notifications. Les services existent mais ne forment pas encore une couche metier complete.

## Fonctionnalites actuelles

### Authentification et comptes

- Connexion par formulaire Symfony avec `LoginAuthenticator`.
- Inscription revendeur via `/register`.
- Creation admin de commerciaux ou revendeurs via `UserController::newcommercial`.
- Roles Symfony : `ROLE_USER`, `ROLE_COMMERCIAL`, `ROLE_ADMIN`, `ROLE_SUPER_ADMIN`.
- Champ metier `User::type` contenant notamment `Revendeur` ou `Commercial`.
- Champ `User::isCommercial` utilise au moment de creation d'utilisateur.
- Entite separee `Commercial` utilisee pour les tournees.

### Revendeurs

- Dashboard utilisateur.
- Creation de commandes par type de carte SIM.
- Consultation de commandes personnelles par statut.
- Consultation des cartes achetees.
- Consultation de bonus, quotas et factures.
- Completion de profil.
- Geolocalisation de l'utilisateur.

### Administrateurs

- Gestion utilisateurs, revendeurs et commerciaux.
- Gestion des commandes.
- Validation de commandes.
- Ventes directes comptoir.
- Gestion des types de cartes SIM.
- Gestion de stock, chapelets et imports CSV.
- Gestion des quotas, bonus et limitations tarifaires.
- Gestion des factures.
- Gestion des zones et tournees.
- Geocodage des clients.
- Reset des usages.
- Configuration de l'agent commercial / societe.
- Gestion des bannieres.

### Commerciaux

- Acces aux tournees.
- Selection de clients pour livraison ou vente terrain.
- Scan de chapelets.
- Creation de commandes validees directement.
- Suivi implicite par champ `soldBy` contenant le nom du commercial.

### Stocks et cartes SIM

- `SimType` decrit les types de cartes, code, prix et quota de cartes offertes.
- `Chapelet` regroupe cinq cartes SIM et porte le type de cartes.
- `PendingSimCards` sert de zone preproduction apres import CSV.
- `CarteSim` represente les cartes disponibles ou reservees en production.
- `LignesCommande` associe une carte SIM a une commande.

### Commandes et ventes

- Commande classique revendeur : creation en attente, quantite par chapelets de cinq cartes, usage incremente.
- Validation par scan de chapelet.
- Vente directe comptoir admin.
- Vente directe terrain commercial avec limitations tarifaires et gestion du quota de cartes offertes.
- Statuts de commande sous forme de chaines : `en_attente`, `en_cours`, `validee`.

### Factures

- Generation de factures `FAC` mensuelles pour commandes non facturees.
- Generation d'avoirs `AVV` basee sur les bonus.
- Mise a jour de paiement.
- Consultation client et admin.
- Export PDF via Dompdf.

### Tournees

- Zones geographiques.
- Tournées associees a l'entite `Commercial`.
- Affectation automatique des clients d'une zone.
- Livraison de clients.
- Cloture de tournee et notification email.

## Roles et permissions observees

### Configuration actuelle

`security.yaml` definit une hierarchie :

- `ROLE_ADMIN` herite de `ROLE_USER` et `ROLE_COMMERCIAL` ;
- `ROLE_COMMERCIAL` herite de `ROLE_USER` ;
- `ROLE_SUPER_ADMIN` herite de `ROLE_ADMIN`.

Les regles globales `access_control` ne protegent que :

- `^/admin` pour `ROLE_ADMIN` ;
- `^/profile` pour `ROLE_USER`.

La majorite des protections repose donc sur des attributs `#[IsGranted(...)]` dans les controleurs, avec des absences notables sur plusieurs endpoints API.

### Probleme de fond

Le profil d'un utilisateur est represente par plusieurs mecanismes concurrents :

- `roles` Symfony ;
- `type` en chaine (`Revendeur`, `Commercial`) ;
- `isCommercial` booleen ;
- `activeRole` ;
- entite `Commercial` separee, reliee aux tournees par email et id.

Cette duplication rend difficile de savoir qui peut voir quoi, qui possede quoi, et comment ajouter un nouveau profil demain.

## Problemes detectes

### Critique

1. Plusieurs endpoints API ne sont pas proteges par `#[IsGranted]` ou par `access_control`.

Exemples observes :

- `/api/users` expose la liste des utilisateurs ;
- `/api/commande` expose les commandes ;
- `/api/commandes/{clientId}` expose les commandes d'un client ;
- `/api/biper/{clientId}` peut reserver un chapelet et valider une commande ;
- `/api/commandes/statistiques` expose les statistiques ;
- `/reset-database/{key}` supprime des donnees avec une cle statique.

2. Risques IDOR sur les ressources chargees par id ou numero.

Exemples observes :

- `UserLignesCommande::showLignesCommande` charge une commande par numero sans verifier qu'elle appartient a l'utilisateur courant ;
- `Factures::factureClientDetail` charge une facture par id sans verifier que la facture appartient au client courant ;
- `FactureToPdfController` genere un PDF par id sans controle d'ownership explicite ;
- `QrcodeController` genere un QR code pour n'importe quel id utilisateur accessible a un `ROLE_USER` ;
- `TourneeController::show` affiche une tournee par id sans verifier qu'elle appartient au commercial courant.

3. Endpoint destructeur de base de donnees.

`DatabaseResetController` supprime commandes, factures, lignes, cartes et chapelets via une route DELETE protegee uniquement par une cle statique presente dans le code et appelee depuis le template de navigation.

4. Secrets et identifiants dans `.env`.

Le fichier `.env` contient des valeurs sensibles applicatives et de messagerie. Ces informations ne doivent pas etre versionnees ni partagees.

5. Absence de tests automatises reels.

Le dossier `tests` contient uniquement `bootstrap.php`. Il n'y a pas de couverture sur les autorisations, les commandes, les factures, les ventes ou les imports.

### Important

1. Logique metier concentree dans les controleurs.

Les controleurs `VentesComptoirAdvindedApiController`, `VentesComptoirApiController`, `CommandeBipApiController`, `FactureController`, `TourneeController` et `UserController` contiennent des workflows complets : validation, calculs, persistence, emails, decisions metier.

2. Statuts et types sous forme de chaines.

Les statuts de commande, les types de compte, les canaux de vente, les statuts de facture et de tournee sont des chaines dispersees. Cela favorise les fautes de frappe et les incoherences.

3. Modelisation des commerciaux incoherente.

Un commercial est parfois un `User` avec `ROLE_COMMERCIAL`, parfois un `User::type = Commercial`, parfois une entite `Commercial`. Les tournees utilisent l'entite `Commercial`, tandis que la connexion et les actions utilisent `User`.

4. Propriete `soldBy` stockee en texte.

Les commandes, chapelets et cartes SIM stockent le nom du commercial dans `soldBy`. Cette approche casse l'historique si le nom change et empeche une autorisation fiable par relation.

5. Facturation fragile.

La generation de factures est declenchee par GET, sans idempotence claire, et modifie plusieurs commandes. `FactureGenerator` reference une methode `findNonFacturedGroupedByClientAndSimType()` absente de `CommandeRepository`.

6. Operations sensibles par GET.

Plusieurs actions mutantes utilisent GET ou des routes consultables : generation de factures, migration de cartes, generation de serial numbers, reset consommation, geocodage.

7. Listener Doctrine avec flush interne.

`UserQuotaListener::preUpdate` persiste et flush dans un evenement Doctrine `preUpdate`. Cela peut provoquer des comportements difficiles a maitriser et devrait etre remplace par un service applicatif ou un event post-transaction.

8. Commande console fragile.

`ResetUserPropertiesCommand` utilise `$this->mailer` sans propriete declaree. En PHP 8.2, les proprietes dynamiques sont depreciees et cela fragilise le traitement.

9. Formulaires admin trop proches des entites.

`CommandeType` expose des champs techniques ou metier bruts : numero, statut, dates, total, user par id. Cela augmente le risque d'incoherence.

10. Templates avec logique et JavaScript inline.

Les templates contiennent beaucoup de logique UI, d'appels API, de scripts inline, de CDN et parfois du contenu rendu en `raw`.

### Moyen

1. Performance et requetes.

De nombreuses pages utilisent `findAll()` ou filtrent en PHP. Les dashboards et API devraient utiliser des requetes agregees et paginees.

2. Nommage heterogene.

On observe des noms melanges francais/anglais, fautes de frappe et variations : `advinced`, `commeciaux`, `qtevalidee`, `code_client`, `consomation`, `TypeSim`.

3. Montants et quantites stockes comme chaines.

`Commande::total`, `SimType::prix`, `Quota::*Quota`, `LignesCommande::prixUnitaire` utilisent des chaines alors qu'il s'agit de montants ou quantites.

4. Contraintes base de donnees incompletes.

Certaines unicites importantes ne sont pas exprimees en base : serial number de `CarteSim` et `PendingSimCards` ont une contrainte Symfony mais pas d'index unique dans la migration observee. Plusieurs colonnes nullable/non nullable devraient etre revues.

5. Assets front disperses.

Le projet a AssetMapper/Stimulus configure, mais l'interface utilise surtout `public/assets`, CDN et scripts inline.

6. Gestion d'erreur utilisateur heterogene.

Les erreurs sont traitees par flash, exceptions, JSON ou redirections selon les pages. Les pages 403/404 existent mais la strategie globale n'est pas encore coherente.

### Mineur

1. Commentaires temporaires et TODO.

Plusieurs fichiers contiennent des commentaires generes ou des TODO conserves.

2. Doublons de templates et fragments.

Il existe des dossiers `_Sidebars`, `_sidebars`, variantes left/right et fragments proches qui meritent une consolidation progressive.

3. Dependances front non formalisees.

`package.json` est vide alors que l'interface depend de librairies externes via CDN.

4. Textes UI incoherents.

Plusieurs libelles contiennent des fautes ou variations de ton. Ce point est mineur techniquement mais visible en demo.

## Base de donnees et relations

### Points solides

- Le domaine principal est identifiable : `User`, `Commande`, `CarteSim`, `Chapelet`, `SimType`, `Facture`, `LignesCommande`, `Zone`, `Tournee`.
- Les relations Doctrine principales existent.
- Des timestamps existent sur plusieurs entites critiques.
- Les quotas et limitations sont modelises comme entites separees.

### Points fragiles

- `User` concentre beaucoup de responsabilites : profil, role, quotas, usages, bonus, geoloc, factures, tournee, livraison.
- `Commercial` duplique une partie de `User`.
- `Commande` garde a la fois une relation `TypeSim` et un champ texte `simType`.
- `Commande` garde a la fois une relation `User` et `code_client` texte.
- `LignesCommande` garde a la fois une relation `CarteSim` et `serialNumber` texte.
- `Usage` a une relation `ManyToOne(cascade: ['persist', 'remove'])` vers `User`, dangereuse pour un enfant de consommation.
- Les montants sont parfois `string`, parfois `float`, sans objet argent ni precision decimale.
- Les suppressions et cascades doivent etre auditees avant toute migration.

## Securite

Les risques majeurs sont :

- endpoints publics ou insuffisamment proteges ;
- absence de voters/ownership centralises ;
- exposition de donnees utilisateur via API ;
- action destructive de reset database ;
- secrets versionnes ;
- actions sensibles par GET ;
- rendu `raw` de messages flash ;
- generation de PDF par id sans autorisation ;
- selection client commercial non restreinte explicitement au perimetre du commercial ;
- absence de politique claire pour les comptes non verifies ou non actives.

## UX/UI

L'interface est fonctionnelle et basee sur Bootstrap, mais elle manque de coherence professionnelle :

- navigation admin chargee ;
- nombreux boutons similaires sans hierarchie claire ;
- scripts inline et appels API frequents dans les templates ;
- tableaux probablement non pagines cote serveur ;
- messages et libelles a harmoniser ;
- actions destructrices visibles dans la navigation ;
- experience mobile a verifier ;
- dashboards utiles mais perfectibles ;
- design system absent.

## Performance

Risques observes :

- appels `findAll()` sur utilisateurs, commandes, cartes, factures ;
- statistiques calculees en PHP au lieu de SQL ;
- polling regulier de certaines API depuis le navigateur ;
- geocodage synchrone avec `sleep(1)` dans une requete web ;
- generation PDF avec chargement CSS distant ;
- import CSV avec flush dans la boucle de creation de chapelet.

## Tests

Etat actuel : pas de tests metier ou fonctionnels significatifs.

Tests prioritaires a creer :

- acces anonyme/interdit aux API sensibles ;
- revendeur ne peut voir que ses commandes, lignes, factures, cartes ;
- commercial ne peut voir que ses tournees/clients autorises ;
- admin peut voir les donnees globales ;
- creation commande revendeur ;
- validation commande par chapelet ;
- vente comptoir admin ;
- vente terrain commercial ;
- generation facture FAC et AVV ;
- import CSV et migration pending vers production ;
- reset mensuel ;
- generation PDF avec autorisation.

## Parties bien concues

- Le projet utilise Symfony 7, Doctrine ORM, Twig, Form, Security et Mailer.
- Les entites principales du domaine sont identifiables.
- Les routes sont en attributs, ce qui facilite l'inventaire.
- Certaines actions destructrices CRUD utilisent deja des tokens CSRF.
- Les dashboards et widgets indiquent une vraie intention produit.
- L'import CSV, les chapelets, la vente terrain et les tournees montrent un domaine metier concret.

## Parties fragiles ou trop debutantes

- Controleurs trop volumineux.
- Autorisations par route plutot que par objet metier.
- API publiques non maitrisees.
- Comptes commerciaux modelises deux fois.
- Statuts et types en chaines dispersees.
- Mots de passe commerciaux envoyes par email en clair apres generation.
- Secrets dans le code ou `.env`.
- Absence de tests.
- Actions metier importantes par GET.
- Calculs de facturation et de limitation imbriques dans les controleurs.
- Donnees sensibles exposees au front via API sans filtrage.

## Refactorisations proposees

1. Securiser immediatement les routes API et les actions destructrices.
2. Ajouter des tests fonctionnels de non-regression sur les acces et workflows critiques.
3. Introduire des voters pour `Commande`, `Facture`, `Tournee`, `User`, `CarteSim`.
4. Clarifier le modele de comptes : `User` comme identite unique, profil metier explicite, suppression progressive de la duplication `Commercial` ou liaison claire avec `User`.
5. Introduire des enums pour statuts et types metier.
6. Extraire les workflows dans des services : creation commande, reservation chapelet, vente comptoir, vente terrain, generation facture, reset usage.
7. Remplacer `soldBy` texte par une relation vers `User` commercial, en gardant une migration douce.
8. Mettre en place pagination/requetes agregees pour dashboards et listes.
9. Externaliser secrets et supprimer l'endpoint de reset database en production.
10. Harmoniser l'interface avec un design system Twig/Bootstrap modernise.

## Conclusion

Le projet dispose d'un vrai socle fonctionnel, mais il doit etre stabilise avant d'etre presente a un operateur ou une grande entreprise. Les premieres phases doivent privilegier securite, tests, ownership et documentation. La refonte visuelle et l'architecture plus propre viendront ensuite, module par module.
