# Verification de la version PHP

## Evolution : conservation du client actif

Le client selectionne est memorise dans le stockage local du navigateur, avec une cle distincte par compte administrateur. La preference est restauree apres F5 et reconnexion, apres validation contre la liste des clients actifs fournie par le serveur. Les selections par le bandeau, le portefeuille, la fiche, la sauvegarde du profil et la vue globale utilisent le meme mecanisme. Un identifiant absent ou suspendu est remplace par un client actif disponible. Les comptes clients restent limites a leur propre espace et ignorent cette preference.

Verification : huit rechargements volontaires controles, changement de compte administrateur, reconnexion, preference invalide, suspension et stockage navigateur bloque. Les 190 controles d'affichage existants passent toujours, sans erreur JavaScript, ressource manquante ou rechargement inattendu. Le stockage indisponible n'empeche pas le suivi dans la page en cours, mais ne permet pas la conservation apres actualisation. Aucune migration ni modification des donnees metier n'est necessaire ; les essais utilisent une base temporaire.

## Evolution : consultation des tickets

Bouton « Voir » dans le suivi et les demandes recentes, pour les administrateurs et les clients. La fiche charge les donnees actuelles depuis l'API, presente statut, priorite, description, metadonnees, temps, cout et tarif HT, ainsi que les photos de demande et de resolution. La lecture ne modifie ni les taches, ni les temps, ni l'historique. Les filtres et le client selectionne sont conserves.

Verification locale : 26 tests HTTP reussis, 190 controles d'affichage sur cinq largeurs (21 ecrans et 17 modales), sans erreur JavaScript, ressource manquante ni rechargement. Controles specifiques : echappement du contenu HTML, affichage des photos, acces client limite a son espace, refus sans session, retour du focus apres fermeture et abandon d'une reponse devenue obsolete apres navigation. Les 27 comparaisons de calcul Node/PHP restent conformes. Tests sur bases temporaires uniquement.

## Evolution : filtre des demandes client

Ajout d'un filtre administrateur « Demandes du client uniquement », fonde sur le role du compte createur. Il se cumule aux filtres existants et s'applique aux statistiques et a la pagination, sans modifier la base. Controle : 25 tests HTTP reussis et 175 controles de mise en page, sans erreur JavaScript ni rechargement de page. Les trois fichiers visuels modifies pour cette evolution sont `index.html`, `js/app.js` et `css/application-theme.css` ; le manifeste ci-dessous reste celui de l'export initial.

## Conversion initiale

Verification locale le 10 octobre 2026, PHP 8.4.15, SQLite et Edge automatise.

- 24 tests HTTP reussis : authentification, clients, photos, taches, chronometres, temps corriges, devis, contrats, prolongations, CSRF, isolation client, fichiers prives, formulaires PATCH et limitation des connexions.
- 8 tests de calcul reussis : objectifs quotidiens, jours de 23/25 heures, calendrier local/UTC, budgets futurs, tarifs nuls et revenus lisses sur 12 mois.
- 27 comparaisons Node/PHP sur une copie des donnees, a trois dates et dans trois fuseaux : memes resultats, revisions de contrat comprises.
- 60 fichiers publics identiques octet pour octet : HTML, JavaScript, CSS, icones et polices.
- 15 tables metier identiques a l'export : 6 clients, 272 taches, 265 saisies de temps, 552 lignes d'historique, 3 comptes. Les 100 taches 3SK sont incluses.
- 6 images privees conservees. Integrite SQLite et cles etrangeres verifiees.
- 20 ecrans et 14 modales controles sur 1440, 1024, 768, 390 et 320 pixels : 170 controles de mise en page, aucune erreur JavaScript ni ressource visuelle manquante, aucun rechargement inattendu.

Les tests utilisent uniquement des bases temporaires. L'application Node et sa base ne sont pas modifiees. Les sessions Node ne sont pas transferees.

La validation sur l'hebergement distant reste a effectuer : version et extensions PHP, permissions, racine publique, reecriture Apache, certificat HTTPS, sauvegardes et cookies securises derriere le proxy. Les verifications locales ne constituent pas une garantie de securite absolue.

## Relancer les tests de developpement

Depuis le depot contenant aussi SupportApp, avec Node et PHP disponibles :

```powershell
$env:PHP_BINARY='C:\wamp64\bin\php\php8.4.15\php.exe'
node SupportVersionJSPHP/tests/run-original-suite.mjs
node SupportVersionJSPHP/tests/run-domain-suite.mjs
node SupportVersionJSPHP/tests/parity.mjs
node SupportVersionJSPHP/tests/run-browser-suite.cjs
```

Le controle navigateur reutilise le scenario local `var/check-supportapp-theme.cjs` et le Playwright de l'environnement de developpement. Ces outils ne sont pas necessaires sur l'hebergement. Les captures generees sont ignorees dans Git et n'ont pas a etre televersees.
