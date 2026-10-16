# Mise en place AJAX de Symboost

Date : 15 octobre 2026. Branche : `codex/ajax-application`.

## Résultat

Les consultations, créations et éditions usuelles s'ouvrent dans une fenêtre modale commune en plein écran, sur ordinateur comme sur mobile. Les autres modales Bootstrap de l'application utilisent également le plein écran. Les formulaires sont soumis sans rechargement complet, puis la liste d'origine est actualisée. Les changements d'écran utilisent Turbo. Les workflows AJAX déjà spécialisés restent responsables de leur traitement.

Le panneau utilise les routes HTML et formulaires Symfony existants : les champs CSRF, fichiers, validations et contrôles d'accès sont transmis au serveur. Les routes HTML restent utilisables directement. Le traitement métier reste côté serveur.

## Couverture

| Écrans ou parcours | Comportement livré |
| --- | --- |
| Administrateurs, revendeurs, commerciaux | Consultation et formulaires en panneau, activation et suppression AJAX, rafraîchissement des listes |
| Quotas, limitations, bonus, types de SIM, zones | Consultation, création et édition en panneau ; suppression et changements de statut asynchrones |
| SIM de production et préproduction | Fiches et formulaires en panneau ; import et publication conservent leur contrôleur AJAX |
| Commandes administrateur et revendeur | Détails en panneau, formulaires asynchrones, conservation des listes ; suivi et historique revendeur en Turbo Frames |
| Factures et avoirs | Aperçu AJAX existant conservé, filtres et résumé actualisés après paiement, téléchargements sans quitter l'écran |
| Tournées et livraisons | Création AJAX, consultation en panneau, confirmations de livraison asynchrones ; géolocalisation actualisant le parcours sans rechargement |
| Ventes comptoir, validation de commandes et ventes terrain | Sélection du client puis scanner dans le panneau ; anciens scripts de scan remplacés par des contrôleurs Stimulus |
| Profil, configuration et bannières | Formulaires asynchrones, aperçu d'image, remplacement d'image enregistré ; import du catalogue et réinitialisation de mot de passe actualisent leur section |
| Connexion, inscription, récupération de mot de passe | Soumission HTML asynchrone ; changement de contexte d'authentification pris en charge par Turbo |
| Cadeaux surprises | Assistant Swup existant conservé, historique et pagination en Turbo Frames, accès aux documents en panneau |
| Maintenance | Confirmation avant consommation remise à zéro ou mise à jour globale des coordonnées ; POST avec CSRF |
| SupportApp et SupportVersionJSPHP | Applications déjà asynchrones : rendu du contenu central conservant la coque, le menu, la position et le focus lors des actualisations locales |

## Fiabilité et comportement visuel

- Fenêtre modale occupant toute la largeur et la hauteur de l'écran, navigation au clavier, retour du focus à l'action d'origine et confirmation avant abandon d'une saisie. La boîte native de confirmation conserve un format compact.
- Recherche, tri, taille de page et pagination des DataTables restaurés après actualisation ; priorité aux actions et défilement horizontal disponible.
- Nettoyage des DataTables, modales et infobulles avant remplacement ; réinitialisation des interfaces après injection ou changement de Turbo Frame.
- Boutons désactivés pendant l'envoi, protections contre la double soumission et messages accessibles de succès ou d'erreur.
- Lectures obsolètes annulées ; aucune annulation ou répétition automatique des écritures. Une erreur réseau invite à vérifier le résultat avant de renvoyer l'action.
- Réponses JSON inattendues ou redirigées vers la connexion rejetées, afin d'éviter un faux succès lorsque la session expire.
- Cache Turbo invalidé après mutation, compteurs et tableaux de bord avertis ; temporisations et requêtes de lecture nettoyées à la sortie des contrôleurs concernés.
- Formulaires à plusieurs sections : une action secondaire ne remplace plus les autres champs en cours de saisie.

## Corrections fonctionnelles identifiées pendant l'intégration

1. Le paiement d'une facture met maintenant à jour son statut utilisé par les filtres, sa date et le résumé. Le total « à recevoir » exclut les factures déjà payées.
2. Les formats de chapelet sont ajoutés ou remplacés via l'API DataTables, afin que les recherches et tris voient les nouvelles données.
3. Le remplacement d'image d'une bannière est enregistré ; les créations exigent une image valide, limitée à 5 Mo et aux formats PNG/JPEG. Une suppression avec CSRF invalide répond 403.
4. Les opérations globales de consommation et de coordonnées ne modifient plus les données à l'ouverture d'un lien GET. Elles demandent un POST et un CSRF. Le reset mensuel possède aussi un CSRF.
5. Le formulaire de tournée possède une URL d'action explicite, utilisable après injection dans un panneau, et une protection contre les envois simultanés.
6. La publication du stock attend la réponse du serveur et actualise le stock à la fermeture du résultat. La géolocalisation met à jour les distances sans `location.reload()`.

La politique de géolocalisation autorise désormais l'origine de l'application (`geolocation=(self)`) afin que le bouton fonctionne depuis une fiche injectée. La demande reste déclenchée par l'utilisateur et soumise à l'autorisation du navigateur.

Aucune migration ni modification du schéma de données n'a été ajoutée pour cette intervention. Les calculs de commande et opérations de paiement restent ceux du serveur. Les changements antérieurs présents dans le répertoire de travail ont été conservés ; la branche contient des modifications locales non commitées.

## Validation effectuée

| Vérification | Résultat |
| --- | --- |
| Suite Symfony complète | 157 tests, 754 assertions, aucune erreur ; 1 test MySQL ignoré |
| Transport AJAX et comportement de paiement JavaScript | 11 tests réussis |
| Suite SupportApp | 28 tests réussis |
| Compilation Twig | 190 templates compilés |
| Syntaxe JavaScript | 41 fichiers contrôlés |
| Syntaxe PHP | 252 fichiers contrôlés |

Les nouveaux tests Symfony couvrent les liens et panneaux, le repli des formulaires HTML/CSRF, une validation de mot de passe rejetée, la création d'une commande revendeur, le paiement et le résumé, la suppression, la création/remplacement d'image de bannière et la protection des opérations de maintenance.

Les tests JavaScript couvrent les réponses de validation, le refus des réponses inattendues, les sessions expirées, l'absence de renvoi automatique, le passage d'une facture des filtres « à régler » vers « réglées », la double soumission et l'échec d'un paiement.

Contrôles dans le navigateur sur une base SQLite de démonstration isolée : connexion administrateur et revendeur, création/édition de zone, conservation du filtre après édition d'un type SIM, confirmation d'abandon, fiche SIM sur viewport mobile, aperçu de facture, consultation et formulaire de commande revendeur, suivi et historique en Turbo Frames. Aucune erreur de console observée sur les parcours vérifiés. Les tests utilisent un mailer nul et ne sollicitent pas la base applicative réelle.

Après la demande de plein écran, contrôle des dimensions de la modale : origine `(0, 0)` et taille identique à la fenêtre en `1280 × 720` et en `390 × 844`. Les 190 templates ont été recompilés après harmonisation des modales Bootstrap.

## Limites de la validation

La suite a été exécutée avec SQLite. Le test d'intégration réservé à MySQL reste ignoré sans serveur MySQL de test. Les 190 templates ont été compilés, mais chaque écran et chaque combinaison de données n'ont pas été parcourus manuellement dans tous les navigateurs.

Les dépendances externes réelles (géocodage, envoi d'e-mails, téléchargement de documents selon les données de production), les permissions de géolocalisation et les volumes de production nécessitent une recette dans l'environnement cible. SupportVersionJSPHP a été contrôlé au niveau de la syntaxe et du code partagé ; son serveur PHP n'a pas fait l'objet d'une recette navigateur dédiée.

Ces résultats réduisent le risque de régression ; ils ne constituent pas une garantie d'absence totale d'impact. Aucun déploiement, push ou changement de la base réelle n'a été effectué.

## Présentation de l'accueil revendeur — 15 octobre 2026

L'accueil revendeur distingue maintenant les services dans des cartes blanches espacées, avec titre, icône et action explicite. Commander et suivre une commande disposent de deux grandes cartes. Bonus, cartes SIM et documents ont leurs blocs dédiés ; les cadeaux et le profil disposent également de leur propre carte. Le suivi par statut et les dernières commandes restent accessibles.

Les styles de l'accueil ont été déplacés dans `assets/styles/reseller_home.css`. Les contrôleurs, données et règles métier sont conservés, ainsi que l'ouverture AJAX en modale plein écran. Sur mobile, les cartes s'affichent sur une colonne ; aucun débordement horizontal de page n'a été constaté à 390 px. Validation : 11 tests de routage/accueil (65 assertions), 9 tests des parcours AJAX (106 assertions), compilation des 190 templates et vérification de la syntaxe de l'entrée JavaScript.

## Assistant de commande revendeur — 15 octobre 2026

Le passage de commande reprend la présentation et les transitions Swup du module de programmation des jeux, dans la modale plein écran. Trois étapes guident le revendeur : choix des cartes SIM, nombre de chapelets, puis récapitulatif et confirmation. Le retour aux étapes précédentes conserve le type et la quantité. Des boutons de quantité courante et le calcul immédiat du nombre de SIM et du total facilitent la saisie.

Les étapes intermédiaires utilisent des lectures GET. Seule la confirmation finale envoie le POST protégé par CSRF. Les prix et quotas sont recalculés par le serveur ; une baisse du quota après l'affichage du récapitulatif bloque la commande. La protection de session associe le brouillon à la commande créée : une confirmation répétée du même brouillon renvoie cette commande sans consommer à nouveau le quota. Les écritures ne sont ni annulées ni répétées automatiquement. Les formulaires HTML restent utilisables sans Swup.

Validation après cette modification : suite Symfony complète de 161 tests et 796 assertions, aucune erreur, 1 test MySQL ignoré ; 16 tests JavaScript réussis ; 190 templates Twig compilés. Les tests ajoutés couvrent les trois étapes, la création HTML et AJAX, les confirmations répétées, le CSRF, l'expiration du brouillon, l'absence de confirmation et les quotas modifiés entre la préparation et l'envoi.

Recette navigateur sur la base de démonstration isolée : transitions Swup dans la modale, total de 10 SIM pour 2 chapelets, retour en arrière avec conservation de la quantité, bouton final activé uniquement après confirmation et affichage mobile à 390 × 844 sans débordement horizontal. L'URL de l'accueil reste inchangée pendant les étapes. Aucune commande réelle n'a été créée et aucune erreur de console applicative n'a été observée.

Fichiers concernés : `templates/interfaces_users/commande/new.html.twig`, `assets/controllers/order_form_controller.js`, `assets/styles/order_wizard.css`, `assets/app.js`, `src/Controller/InterfacesUsers/UserCommandeController.php`, `src/Service/ResellerOrderWizard.php`, `tests/Ui/AsyncWorkspaceTest.php` et `tests/Ui/order_wizard.test.mjs`.

## Espace commercial et récapitulatif des livraisons — 15 octobre 2026

L'accueil commercial reprend les cartes séparées de l'espace revendeur : servir un client, consulter ses tournées, suivre les compteurs et retrouver les prochains clients. Le tableau de bord utilise quatre requêtes avec des aperçus limités. La liste des clients est paginée par vingt, avec recherche en Turbo Frame et ouverture des livraisons en modale plein écran.

Chaque client dispose d'une carte avec son identité, son adresse, sa tournée et trois repères : SIM offertes restant à remettre, commandes en préparation et SIM déjà scannées sur le terrain. La fiche de livraison présente les coordonnées du client, le détail par type de SIM, le quota offert et sa progression, le scanner et les ventes enregistrées avec leur montant. Les cartes passent sur une colonne sur mobile.

Le récapitulatif des cartes offertes convertit le quota de chapelets en SIM (cinq par chapelet), déduit la consommation déjà enregistrée et borne le restant à zéro. Les commandes client partiellement validées, y compris les cadeaux du jeu, apparaissent séparément avec leur quantité restante. Les scans terrain affichés correspondent aux ventes non facturées du commercial connecté. Le calcul partage au maximum quatre requêtes entre tous les clients de la page, sans requête par carte.

Le scanner reçoit les ventes et le récapitulatif dès le rendu initial. Après un scan, une seule lecture actualise ensemble les ventes et le récapitulatif ; l'accueil est également averti. Les écritures utilisent un CSRF, bloquent les envois simultanés et ne sont jamais répétées automatiquement après une erreur réseau. Un code incomplet ne déclenche pas de scan. Les lectures périodiques s'arrêtent lorsque la fiche est masquée et sont nettoyées à sa fermeture.

Les listes, liens QR, lectures API et écritures vérifient l'affectation du client au commercial. Un client détaché de sa tournée par le traitement existant des cartes offertes reste consultable uniquement avec une vente terrain non facturée de ce commercial et une tournée ouverte dans la même zone. Le scan utilise la tournée affectée au client, au lieu d'une tournée quelconque. Une configuration sans type de carte offerte affiche un état vide.

Les règles de prix et de quota sont conservées. Les commandes client gardent leur validation dans le module Commandes ; le scanner terrain ne les valide pas. Le bouton final conserve son traitement existant de vérification des ventes en attente de facturation. Aucune migration ni modification de la base réelle n'a été effectuée pour cette intervention.

Validation finale : 171 tests Symfony, 905 assertions, aucune erreur et un test MySQL ignoré ; 22 tests JavaScript réussis ; 192 templates Twig compilés. Les tests couvrent notamment le périmètre commercial, le CSRF, les doubles scans, les quantités restantes, la mise à jour après un scan offert et le nombre de requêtes du récapitulatif.

Recette sur une base SQLite de démonstration isolée avec mailer nul : accueil, tournées, recherche et effacement du filtre en AJAX, ouverture des livraisons, récapitulatif sur ordinateur et mobile. À 390 × 844, la modale occupe toute la fenêtre, sans débordement horizontal ; la recherche conserve l'URL de l'accueil. Aucune erreur de console applicative observée. Les écritures ont été vérifiées dans les tests isolés, sans commande ni livraison réelle.

Captures : `var/tmp/commercial-home-desktop.jpg`, `var/tmp/commercial-clients-recap-desktop.jpg`, `var/tmp/commercial-clients-recap-mobile.jpg`, `var/tmp/commercial-delivery-recap-desktop.jpg` et `var/tmp/commercial-delivery-recap-mobile.jpg`.

Fichiers principaux : `src/Service/CommercialWorkspace.php`, `src/Service/CommercialDeliverySummary.php`, `src/Controller/CommercialWorkspaceController.php`, `templates/interfaces_commercial/`, `templates/interfaces_admin/advinced/ventes_comptoir.html.twig`, `assets/styles/commercial_home.css`, `assets/styles/commercial_delivery.css`, `assets/controllers/commercial_dashboard_controller.js` et `assets/controllers/delivery_scanner_controller.js`. Les contrôleurs de scan et de validation, la sélection du client et la navigation partagée ont également été adaptés. Tests : `tests/Ui/CommercialWorkspaceTest.php` et `tests/Ui/delivery_scanner.test.mjs`.

Les changements restent locaux sur `codex/ajax-application`, sans commit, push ni déploiement. Le test MySQL et les services externes réels restent à vérifier dans l'environnement cible.

## Menu du compte commercial — 15 octobre 2026

Le menu plein écran du commercial présente maintenant un bandeau d'accueil, deux cartes d'accès direct (« Servir un client » et « Mes tournées »), puis une carte de compte avec identité, adresse e-mail, profil et déconnexion. Les cartes utilisent la même présentation que l'accueil revendeur et passent sur une colonne sur mobile. Le bloc « Mon parcours terrain » reste retiré de l'accueil commercial.

Les accès aux clients, tournées et profil s'ouvrent dans la modale AJAX commune et rendent le focus au menu après fermeture. Le tableau de bord conserve sa navigation Turbo. Cette présentation est réservée au rôle commercial sans rôle administrateur ; les menus des autres rôles conservent leur contenu.

Validation : 16 tests existants de coque et de routage réussis (117 assertions), 193 templates Twig compilés. Vérification navigateur des trois liens AJAX, du retour au menu, des dimensions plein écran en 1280 × 720 et 390 × 844, de l'absence de débordement horizontal sur mobile et des erreurs de console (aucune observée). Captures sur la base de démonstration isolée : `var/tmp/commercial-menu-desktop.jpg` et `var/tmp/commercial-menu-mobile.jpg`.

Fichiers : `templates/_nav/_nav.html.twig`, `templates/_nav/_commercial_account.html.twig` et `assets/styles/commercial_home.css`.

## Menu du compte revendeur — 15 octobre 2026

Le revendeur dispose de la même présentation que le commercial : bandeau d'accueil, grandes cartes pour commander et suivre ses commandes, carte de compte avec profil et déconnexion. Une section « Mes services » propose des accès séparés aux cartes SIM, bonus, cadeaux, factures et avoirs. Le suivi ouvre l'historique complet, où figurent les statuts et le détail des commandes.

Les sept accès (nouvelle commande, historique, SIM, bonus, cadeaux, factures et profil) utilisent la modale AJAX plein écran. Ils conservent les routes, les formulaires et les traitements existants. Le menu revient au premier plan avec le focus sur le lien d'origine après fermeture d'une fiche. Les services s'affichent sur quatre colonnes sur ordinateur, deux sur tablette et une sur petit écran.

La présentation commune est regroupée dans `templates/_nav/_account_hub.html.twig` et `assets/styles/account_workspace.css`, importé dans `assets/app.js`. Les variantes `templates/_nav/_commercial_account.html.twig` et `templates/_nav/_reseller_account.html.twig` définissent uniquement leurs textes et accès. Le sélecteur de rôle dans `templates/_nav/_nav.html.twig` conserve le menu administrateur.

Validation : 16 tests existants de coque et de routage réussis (117 assertions), 195 templates Twig compilés et syntaxe de l'entrée JavaScript contrôlée. Recette sur la base SQLite de démonstration : sept ouvertures AJAX vérifiées, URL de l'accueil conservée, retour au menu, présentation commerciale commune, rendu mobile plein écran à 390 × 844 sans débordement horizontal. Aucun achat, échange de bonus ni changement de profil n'a été effectué.

Un message de console Bootstrap relatif à la fermeture d'une modale a été observé lors de la déconnexion initiale du compte commercial de démonstration ; la déconnexion a abouti à l'écran de connexion. Les sept ouvertures du menu revendeur ont ensuite fonctionné. Captures : `var/tmp/reseller-menu-desktop.jpg`, `var/tmp/reseller-menu-services-desktop.jpg` et `var/tmp/reseller-menu-mobile.jpg`.

## Récapitulatif progressif de commande — 16 octobre 2026

Le bloc latéral de l'assistant de commande adopte une présentation compacte avec titre d'étape, type de carte choisi et disponibilité. À la première étape, les quantités commandées, le nombre de SIM et le total ne sont pas rendus, même lorsqu'une quantité a été conservée après un retour en arrière.

À l'étape « Quantité », le bloc invite à saisir le nombre de chapelets. Les quantités et l'estimation apparaissent uniquement pour une saisie valide ; vider le champ ou dépasser le quota masque de nouveau ces chiffres. À la confirmation, le récapitulatif complet inclut également la disponibilité après commande. Sur mobile, ce bloc reste consultable sous le formulaire.

Les transitions Swup, la conservation du choix et de la quantité, la validation finale avec CSRF et la protection contre les confirmations répétées sont conservées. Validation : 14 tests des parcours AJAX réussis (171 assertions), 8 tests JavaScript de l'assistant réussis, 195 templates Twig compilés. Les nouveaux cas vérifient la progression des informations, le retour à la première étape, l'effacement ou l'invalidité de la quantité et la confirmation obligatoire.

Recette navigateur sur la base de démonstration isolée : trois étapes, sélection de deux chapelets donnant dix SIM, montant actualisé, retour en arrière conservant la quantité tout en masquant l'estimation à l'étape 1, URL de l'accueil conservée et affichage mobile à 390 × 844 sans débordement horizontal. Aucune erreur de console observée et aucune confirmation finale envoyée. Captures : `var/tmp/order-preview-step-1.jpg`, `var/tmp/order-preview-step-2.jpg`, `var/tmp/order-preview-step-3.jpg` et `var/tmp/order-preview-mobile.jpg`.

Fichiers : `templates/interfaces_users/commande/new.html.twig`, `assets/styles/order_wizard.css`, `assets/controllers/order_form_controller.js`, `tests/Ui/AsyncWorkspaceTest.php` et `tests/Ui/order_wizard.test.mjs`.

## Points d'entrée du code

- `assets/lib/async_workspace.js` : panneaux, soumission des formulaires et actualisation des zones.
- `assets/lib/async_ui.js` : transport, confirmations et cycle de vie des fragments.
- `assets/app.js` et `assets/bootstrap.js` : initialisation générale et contrôleurs Stimulus.
- `templates/components/_async_workspace.html.twig` et `assets/styles/async_workspace.css` : panneau et confirmation.
- `tests/Ui/AsyncWorkspaceTest.php`, `tests/Ui/async_transport.test.mjs`, `tests/Ui/invoice_payment.test.mjs` : tests ajoutés.
- `tests/Support/AsyncUiEnvironment.php`, `async_browser_fixture.php` et `async_browser_router.php` : données et serveur de démonstration isolés.
