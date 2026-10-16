# Cadeaux surprises

## Regles confirmees

- La quantite de campagne est un nombre de chapelets : 1 = 5 cartes SIM.
- Chaque gain cree une commande client ordinaire en attente de preparation,
  avec une quantite en SIM egale a cinq fois la quantite de campagne.
- Les cadeaux ne consomment ni quota habituel ni bonus du revendeur.
- Le prix catalogue est HT par SIM, fige a l'activation. La TVA est de 20 %.
  Une facture et un avoir integral lie sont emis ensemble : rien a payer.
- Le plafond global compte les cadeaux attribues ; le plafond par revendeur
  compte ses gains dans la campagne. L'audience est choisie dans l'assistant.

## Activation et administration

L'assistant utilise Swup pour les cinq ecrans et AJAX pour les sauvegardes.
La case de confirmation deverrouille le bouton de lancement a l'etape 5.
Le serveur exige aussi la confirmation, un jeton CSRF et une revision a jour.

Le module est active par `surprise_gifts_enabled: true` dans
`config/services.yaml`. Ce parametre permet une mise en maintenance globale.
Les campagnes peuvent etre consultees, suspendues, modifiees puis reprises,
ou terminees. Les changements de programmation invalident les anciens creneaux.
Une reprise conserve le prix fige, sauf si le type de SIM a ete remplace.

## Apparition automatique

Le tableau de bord interroge `/api/cadeaux/disponible` toutes les 12 secondes,
sans actualisation. Les requetes s'arretent dans un onglet masque et reprennent
a son retour. Une interruption reseau ralentit les essais.

Le planificateur serveur utilise une graine privee par campagne et un HMAC par
revendeur, date, version et apparition. Les creneaux couvrent la journee entiere
dans le fuseau Europe/Paris. Une connexion tardive ne les deplace pas et ne
reinitialise jamais le delai. Le compteur est cale sur l'heure du serveur.

Le delai de reclamation commence au debut du creneau. Une fois ce delai ecoule,
le cadeau peut rester visible jusqu'a la fin d'affichage, sans pouvoir etre
reclame. Animations et confettis respectent la preference de mouvement reduit.

## Attribution et securite

`SurpriseGiftService` verrouille la campagne, puis le revendeur et l'apparition
dans une transaction Doctrine. Les limites sont relues apres acquisition du
verrou. Le serveur verifie le proprietaire, l'eligibilite actuelle, la periode,
la version de programmation, les dates du creneau et les deux plafonds.

Une reclamation repetee retourne le gain initial, meme apres expiration ou
epuisement. Les liens uniques vers l'apparition, la commande et les documents
completent les verrous contre les attributions multiples. Toute erreur annule
commande, documents, gain, compteurs et reservations de numeros.

- Commandes : entite `Commande`, canal client, preparation/livraison existante.
- Documents : `Facture`, `LigneFacture`, `InvoiceService::createGiftDocuments()`
  et numerotation `InvoiceNumberingService`, sans systeme comptable parallele.
- `OrderNumberingService` reserve atomiquement les numeros CDE et est partage
  avec les parcours automatiques de creation de commande existants.
- Les cadeaux sont marques factures pour eviter une seconde facturation
  mensuelle. Le badge CADEAU figure aussi sur les documents PDF.
- Les API sont authentifiees, reservees aux revendeurs et non mises en cache.
  La reclamation exige un POST et un jeton CSRF. Le JavaScript ne decide aucun gain.
- La campagne passe a l'etat epuise des que le dernier cadeau est attribue.

La migration additive `Version20261014150000` conserve documents et historiques ;
son retour arriere automatique est volontairement interdit.

## Statistiques et verification

Les statistiques distinguent authentifications, visites du tableau de bord,
revendeurs exposes et gains. Le polling n'est pas compte comme une connexion.
Les mesures de frequentation commencent a l'installation du module.

Les tests SQLite couvrent attribution, chapelets, avoir integral, quotas
inchanges, idempotence, limites, expiration, proprietaire, CSRF et rollback.
Le test MySQL optionnel `SurpriseGiftConcurrencyTest` lance quatre processus
simultanes sur le dernier cadeau. Il cree une base locale temporaire nommee
`symboost_gifts_test_*`, puis la supprime, sans toucher a la base applicative.
Pour le lancer, definir `SURPRISE_MYSQL_TEST=1` avant PHPUnit.

`tests/Support/surprise_browser_fixture.php` cree une base SQLite de test dans
`var/surprise-browser-test.sqlite`, avec des comptes fictifs. Le serveur de test
doit pointer explicitement vers cette base et importer ses variables
d'environnement (`variables_order=EGPCS` avec le serveur PHP local).
