# Stripe : développement et tests locaux

Le module utilise Stripe Checkout Elements et le SDK PHP officiel. Les nouvelles
tentatives affichent les champs de carte dans l'espace revendeur, sur `/paiement/{id}`.
Le courriel est fourni depuis le compte connecté sans champ visible. Le
récapitulatif et le montant restent dans la colonne de gauche, sans doublon Stripe.
Stripe.js est chargé depuis Stripe uniquement sur cet écran. Les anciennes
tentatives hébergées gardent leurs paramètres d'origine pour toute récupération.
Leur reprise explicite permet de les remplacer par le parcours carte, uniquement
après clôture distante de la session précédente.
Les montants sont calculés par Symboost en euros, sans quantité ni prix modifiables
sur la page Stripe. Les clés réelles de production ne sont pas utilisées pour ces essais.

## Configuration

1. Créer une Sandbox Stripe dédiée aux essais.
2. Installer les dépendances verrouillées : `composer install`.
3. Appliquer les migrations sur la base **locale**, puis démarrer Symfony :

```powershell
php bin/console doctrine:migrations:migrate --no-interaction
symfony server:start --port=8000 -d
```

4. Ajouter les variables de `docs/stripe-local.env.example` dans `.env.local`,
   en conservant ses autres paramètres. Ce fichier est exclu de Git.
5. Renseigner la clé serveur de **test**, de préférence restreinte. Le module crée,
   lit, liste et expire des Checkout Sessions : la clé doit autoriser ces opérations.
   Elle doit aussi pouvoir lire et annuler un PaymentIntent pour libérer sans risque
   la réservation d'un paiement différé qui a échoué.
   Une erreur de permission Stripe conserve la réservation pour permettre une reprise.
6. Renseigner aussi la clé publique `STRIPE_PUBLISHABLE_KEY`, du même compte et du
   même environnement que la clé serveur. Elle commence par `pk_test_` pour les essais.
7. Ouvrir le site avec **https://127.0.0.1:8000**, comme `APP_PUBLIC_URL`.
   Si le projet utilise explicitement HTTP en local, aligner cette variable et les
   URL du listener sur cette adresse ; la production exige HTTPS.

`STRIPE_SECRET_KEY` attend une clé `sk_test_...` ou `rk_test_...` ; une clé
publique `pk_test_...` à cet emplacement empêche le démarrage du listener et la
création des paiements. `STRIPE_PUBLISHABLE_KEY` attend la clé publique du
**même compte de test**. Mélanger les clés de deux comptes provoque une erreur
`No such checkout.session` lors du chargement, même si la création côté serveur
a réussi. Le secret webhook ne corrige pas une paire de clés incohérente.

Une session déjà créée reste rattachée à son compte Stripe d'origine. Après un
changement de compte, ne pas réutiliser cette tentative avec les nouvelles clés
et ne pas libérer son quota sans vérification distante avec les anciennes clés.
Les nouvelles commandes utilisent la paire désormais configurée.

Une `ApiConnectionException` à la création ou à la reprise conserve le quota et
la même tentative. Le journal `Stripe Checkout unavailable` contient désormais
`network_errno` et `transport_error` : le numéro et le message cURL réels sont
conservés, les clés Stripe, les client secrets et les identifiants de proxy sont
masqués. Le détail reste dans les logs serveur, sans être montré au revendeur.
Sur l'hébergement, après un essai sur la même tentative, lire la dernière entrée :

```bash
grep -F '"transport_error"' var/log/prod.log | tail -n 1
```

Un test SSH réussi ne suffit pas à valider le PHP web : leurs configurations et
droits d'accès aux certificats peuvent différer. Le détail cURL doit déterminer
le correctif d'hébergement ; la vérification TLS reste activée.

## Notifications locales

Installer la [Stripe CLI](https://docs.stripe.com/stripe-cli), puis :

```powershell
stripe login
stripe listen --events checkout.session.completed,checkout.session.expired,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed --forward-to https://127.0.0.1:8000/stripe/webhook
```

Copier le secret `whsec_...` affiché par **ce listener** dans
`STRIPE_WEBHOOK_SECRET`, puis vider le cache local si nécessaire :
`php bin/console cache:clear`. Le secret du listener CLI est distinct de celui
d'un endpoint créé dans le Dashboard. Laisser le listener actif pendant les essais.
Les clés et le secret ne doivent pas être envoyés dans le chat ni ajoutés au dépôt.

Sur ce poste, le wrapper local `var/tools/stripe-listener.php` utilise la clé
serveur de `.env.local` sans l'afficher. `prepare` synchronise le secret du
listener dans ce fichier, puis `listen` reste actif pour recevoir les événements :

```powershell
php var/tools/stripe-listener.php prepare https://127.0.0.1:8000/stripe/webhook
php var/tools/stripe-listener.php listen https://127.0.0.1:8000/stripe/webhook
```

## Parcours à tester

La migration `Version20261111160000` ajoute le mode de présentation immuable du
paiement. Les enregistrements historiques restent `hosted_page` ou `embedded_page`.
Les nouvelles tentatives portent le profil applicatif immuable `elements_card`,
envoyé à Stripe sous `ui_mode=elements` (API Stripe `2026-10-28.endive`, SDK PHP 22.1).
Les tentatives `embedded_card` conservent leur ancienne requête en
`ui_mode=embedded_page` ; leur remplacement explicite clôture d'abord la session
ancienne, sans doubler la réservation.
Il faut appliquer cette migration ainsi que `Version20261111170000` avant
d'activer le nouveau code sur un autre serveur.

Le courriel du revendeur authentifié est copié côté serveur dans la tentative,
puis fourni à Stripe uniquement lors de la création via `customer_email`. Le champ
courriel du Payment Element est masqué avec `billingDetails.email=never`. Une
adresse envoyée par le navigateur n'est jamais utilisée pour ce préremplissage.
Le SDK ne doit pas réécrire cet e-mail dans `defaultValues` ou `confirm` : Endive
refuse une modification lorsque `customer_email` est déjà fixé. De même,
`return_url` est fixé côté serveur et `confirm` reçoit seulement
`redirect: 'if_required'`, sans doublon `returnUrl`.
La valeur reste figée lors des reprises afin de conserver la même requête Stripe
si le compte change d'adresse entre-temps. Les anciennes tentatives ne sont pas
modifiées par un remplissage SQL rétroactif : le bouton **Afficher le formulaire
prérempli** clôture d'abord la session ancienne, puis ouvre la nouvelle tentative
avec le courriel du compte. Un paiement déjà payé ou en traitement n'est pas recréé.

Le formulaire appelle un endpoint POST protégé par connexion, ownership et CSRF.
Celui-ci vérifie auprès de Stripe les identifiants, le montant, la devise et le mode
test/réel avant de fournir le client secret éphémère. Ce secret n'est ni enregistré
en base ni inclus dans le HTML, et sa réponse est privée et non mise en cache.
Une session complète en attente de règlement n'est pas remontée comme payable.

Après un paiement par carte, le callback Stripe retourne vers la vérification
serveur dans Symboost. Les moyens de paiement exigeant une autorisation bancaire
peuvent quitter temporairement le site puis revenir à la même page. Les webhooks
restent indispensables même si le client ferme son navigateur.
Les règles `Permissions-Policy` et COOP permettent les seuls cadres Stripe et les
popups des wallets sur l'écran d'une tentative intégrée en cours ; les autres
pages conservent leurs protections générales.

Références officielles : [Checkout intégré](https://docs.stripe.com/checkout/embedded/quickstart)
et [comportement des redirections](https://docs.stripe.com/payments/checkout/custom-success-page?payment-ui=embedded-page).

Utiliser un revendeur local activé, avec un quota positif sur les types choisis.
Le stock peut être nul : seule la disponibilité du quota intervient à la commande.
Le serveur limite les moyens de paiement aux cartes avec
`allowed_payment_method_types=['card']`. Le Payment Element désactive les wallets
Apple Pay, Google Pay et Link ; l'ancien formulaire intégré utilise
`wallet_options.link.display=never`. Amazon Pay, Klarna, Bancontact et les autres
types ne sont donc pas proposés. L'API Endive refuse l'ancien paramètre
`payment_method_types` ; le filtre actuel a été accepté par le compte Stripe de test.
Les anciennes requêtes idempotentes restent inchangées. Une reprise de leur formulaire
expire d'abord la session auprès de Stripe, puis crée une unique tentative carte
avec les mêmes quantités et un prix à nouveau vérifié. Une session déjà payée ou
en cours de confirmation n'est jamais remplacée par un nouveau paiement.
Un moyen à confirmation différée conserve le quota réservé tant que Stripe ne confirme
pas sa réussite ou l'annulation définitive de son PaymentIntent après échec.

- Composer le panier et vérifier le récapitulatif, puis « Payer et commander ».
- Paiement accepté : carte de test `4242 4242 4242 4242`, date future et CVC à trois chiffres.
- Paiement refusé : `4000 0000 0000 0002`.
- Authentification 3D Secure : `4000 0025 0000 3155`.
- Abandon : retour depuis Checkout, puis reprise ou annulation explicite.
- Double clic et notification répétée : une seule commande, facture et consommation.
- Prix ou format modifié pendant le paiement : la commande conserve le récapitulatif payé.
- Panier à 0 € : confirmation directe, facture à 0 € et décompte normal du quota.

Une tentative en attente apparaît au-dessus du catalogue et dispose d'une page de
suivi privée. Un paiement refusé reste reprenable jusqu'à l'expiration de la session.
Le retour navigateur ne suffit jamais à déclarer le paiement réussi : Symboost
relit la session auprès de Stripe et vérifie référence, montant, devise et environnement.

## Quotas et factures

La réservation est séparée du compteur consommé. Elle dure le temps du paiement
(session d'une heure) et n'est libérée qu'après confirmation distante de son
expiration ou annulation. Une remise à zéro mensuelle des usages n'efface pas les
réservations. La validation du paiement transforme la réservation en consommation,
enregistre la commande et sa facture réglée dans la même transaction.
La commande est ensuite préparée et livrée normalement ; elle est déjà facturée
et n'entre plus dans la génération mensuelle.

Pour vérifier les sessions si une notification a été manquée :

```powershell
php bin/console app:stripe:reconcile
```

La commande peut être exécutée périodiquement par le planificateur local. Si la
création Stripe a répondu par une erreur réseau avant l'enregistrement de son ID,
la reprise réutilise la même clé d'idempotence. Après expiration et cinq minutes de
marge, une recherche distante récupère la session ou confirme son absence avant
de libérer le quota. Une panne Stripe laisse le quota réservé jusqu'à vérification.

La vérification recherche aussi immédiatement une session dont l'ID n'aurait pas
été enregistré. Lors d'une annulation sans ID, Symboost retrouve la session ou
rejoue la même requête idempotente pour lever l'incertitude, puis l'expire chez Stripe.
Un rejet définitif de création (HTTP 400 de validation ou conflit de paramètres
avec l'ancienne requête) clôture la tentative uniquement si la recherche complète
confirme qu'aucune session n'existe. Une erreur réseau, un accès refusé, une requête
encore en cours ou une recherche indisponible conservent la réservation.
La création est sérialisée avec les autres tentatives du compte ; une reprise tardive
ne peut pas recréer une session après clôture. Le lien « Recomposer ma commande »
reprend les quantités et fait vérifier à nouveau les prix et le quota actuels.

Les tests automatisés utilisent SQLite en mémoire et un double Stripe ; ils ne
déplacent aucun argent et n'exigent aucune clé. Le parcours interactif a également
été vérifié avec le compte Stripe fourni en mode test et une base locale isolée.
Cette version ne fournit pas encore
d'action de remboursement ni de traitement des litiges dans Symboost.

## Déploiement futur

Le domaine prévu est `https://sym-boost.com`. Le déploiement et l'activation des
paiements réels sont une étape distincte. Déployer sources, `composer.lock` et
migration ensemble. Pour les essais hébergés, conserver `STRIPE_LIVE_MODE=0`.
L'endpoint distant sera `https://sym-boost.com/stripe/webhook` (événements Checkout v1 au format Snapshot) ; son secret devra
être celui du Dashboard, avec la bonne Sandbox sélectionnée.

Si le serveur local fonctionne déjà en HTTPS, utiliser son URL exacte dans
`APP_PUBLIC_URL` (par exemple `https://127.0.0.1:8000`) et ouvrir le site avec
la même adresse. Le certificat local doit être accepté normalement par le navigateur.

Références : [Checkout](https://docs.stripe.com/payments/checkout),
[notifications Stripe](https://docs.stripe.com/webhooks),
[cartes de test](https://docs.stripe.com/testing),
[clés API](https://docs.stripe.com/keys).

## Vérification du checkout carte du 11 novembre 2026

Le compte de test Symboost a été vérifié après correction de la paire de clés.
Le listener a atteint l'état `Ready`, son secret local a été synchronisé et
l'événement d'expiration d'une session technique a reçu une réponse HTTP 200
de `/stripe/webhook`. Cette session `ui_mode=elements`, carte uniquement et
courriel fourni côté serveur, a été immédiatement expirée sans paiement ni
commande en base. La tentative locale de 43,20 € créée sur l'ancien compte
Pro mobile reste distincte et n'a pas été annulée avec les clés Symboost.

Le formulaire simplifié dispose de 13 tests JavaScript, notamment la confirmation
unique, le refus de carte, l'incertitude réseau, la vérification du montant et la
destruction des champs lors d'une navigation. Dernière suite complète : 89 tests
JavaScript réussis ; 470 cas PHP, 465 réussis et 5 cas MySQL ignorés sur SQLite,
3 279 assertions. Après correction des deux paramètres réécrits à tort par le SDK
(e-mail au chargement, URL de retour lors de la confirmation), les 13 tests ciblés
du formulaire réussissent. Les doubles de test reproduisent désormais les rejets
d'Endive pour empêcher leur réintroduction.

Un essai interactif du formulaire simplifié a ensuite été réalisé dans le
navigateur intégré, avec les clés du compte Symboost et une nouvelle base SQLite
isolée sur le port 8011. La carte fictive refusée affiche « Votre carte a été
refusée » ; le remplacement par la carte fictive acceptée mène à « Votre commande
est confirmée ». La relecture Stripe et SQL confirme une seule tentative payée de
5 €, une commande en attente de préparation, sa facture réglée par Stripe, un
chapelet consommé sur cinq et aucun stock pour le type testé. Aucune donnée de la
base habituelle n'a été utilisée pour cet essai. Capture du formulaire sans les
blocs doublons : `var/ui-proof/stripe-formulaire-simplifie.png`.

Préremplissage du courriel : 58 tests ciblés de paiement réussis (355 assertions),
dont l'adresse issue de l'utilisateur connecté malgré un formulaire falsifié, la
valeur conservée pendant une reprise et le remplacement d'un ancien formulaire
sans double réservation. Les associations Doctrine et les deux vues de paiement
sont valides. La vérification visuelle de ce dernier changement n'a pas pu être
effectuée, la fenêtre Chrome revendeur étant réduite.

- Suite PHP : 464 cas, 459 réussis, 5 tests de concurrence MySQL ignorés sur
  SQLite ; 3 209 assertions. JavaScript : 83 tests réussis.
- Les tests couvrent le remplacement idempotent d'une ancienne tentative,
  le maintien d'une unique réservation, le refus de remplacer un paiement payé
  ou en traitement, l'ownership, le CSRF et l'absence de doublon de commande.
- Le compte Stripe de test a accepté `allowed_payment_method_types=['card']`
  et `wallet_options.link.display=never`. La session technique de validation
  d'API a été immédiatement expirée, sans paiement ni écriture dans la base.
- Le formulaire carte a été observé dans le Chrome de l'utilisateur sur
  `https://127.0.0.1:8000` : champs de carte présents, absence de Link, Amazon Pay,
  Klarna et Bancontact. Le récapitulatif et le formulaire ont été contrôlés à
  390 pixels, puis l'affichage habituel a été restauré.
- La tentative applicative créée pour ce contrôle a ensuite été annulée via
  son formulaire. Stripe a confirmé l'expiration et le quota visible est revenu
  de trois à quatre chapelets. Aucun paiement ni création de commande/facture
  n'a été validé par l'assistant pendant cette vérification.
- Captures locales : `var/ui-proof/stripe-carte-design.jpg` et
  `var/ui-proof/stripe-carte-mobile.jpg` (fichiers de contrôle ignorés par Git).

## Vérification du 10 novembre 2026

- Suite PHP après correction des reprises : 435 cas, 430 réussis,
  5 cas de concurrence réservés à MySQL ignorés ; 2 927 assertions.
  Après ajout des deux scénarios web reproduisant les boutons « Réessayer » et
  « Annuler » sur une tentative ancienne sans session, les 41 tests ciblés Stripe
  réussissent (182 assertions).
- JavaScript : 73 tests réussis, dont redirection Stripe et refus des liens de paiement non autorisés.
- Services Symfony, associations Doctrine et vues de paiement/catalogue valides.
- Migration `Version20261110130000` appliquée uniquement à `symboostbdd` sur `127.0.0.1`.
- Compte Stripe fourni connecté en mode test ; aucun paiement réel.
- Essai interactif de 5 € sur une base SQLite séparée des données habituelles :
  carte refusée, nouvelle tentative acceptée, retour sur « Votre commande est confirmée ».
- Notification `checkout.session.completed` reçue par le listener local et traitée en HTTP 200.
- Vérification distante et locale concordante : session Stripe `complete` / `paid`,
  une commande en attente de préparation, facture réglée par Stripe de 5 €,
  un chapelet consommé sur cinq et aucun stock saisi pour le type commandé.
- Compatibilité vérifiée avec l'API `2026-09-30.endive` : les moyens de paiement
  sont gérés par les réglages du compte, sans paramètre `payment_method_types` à la création.
  Le parcours carte ajouté le 11 novembre utilise le filtre `allowed_payment_method_types`.
- Le catalogue affiche les quotas et l'indicateur cadeau ; les dates figurent dans la fiche de détail.
  Les profils standards sont affichés dans l'ordre Starter, Advanced, Premium, Supreme,
  y compris pour les anciens libellés français, sans changement d'identifiant ou de plafond.
- Le parcours de commande et le retour Stripe ont été vérifiés dans le navigateur intégré.
  La revue visuelle complète des fiches du catalogue reste distincte de cet essai de paiement.
- Correction de deux tentatives locales anciennes rejetées par Stripe pour conflit
  de paramètres d'idempotence : absence de session vérifiée, tentatives clôturées,
  aucune commande créée et aucune réservation restante.
