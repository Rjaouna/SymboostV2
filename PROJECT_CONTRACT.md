# Contrat technique du projet Symboost

## Objectif du contrat

Ce document fixe les regles a respecter pendant la stabilisation et la refonte de Symboost. Il sert de reference avant toute modification importante du code, de la base de donnees, des regles metier ou de l'interface.

## Regle principale

Les fonctionnalites existantes ne doivent pas etre supprimees ou cassees.

Une fonctionnalite existante peut etre corrigee, securisee, optimisee, simplifiee, restructuree, amelioree ou rendue plus professionnelle, mais son objectif fonctionnel doit rester disponible, sauf lorsqu'un bug ou une incoherence metier est explicitement identifie.

Toute modification importante d'une regle metier doit etre justifiee dans le rapport de refactoring ou dans une note de changement associee.

## Produit actuel

Symboost est une application Symfony de gestion operationnelle autour de cartes SIM. Elle couvre notamment :

- les comptes administrateurs, revendeurs et commerciaux ;
- la gestion des revendeurs et commerciaux ;
- les quotas et bonus par client ;
- le stock de cartes SIM, les types de cartes et les chapelets ;
- l'import CSV de cartes en preproduction puis leur migration en production ;
- les commandes clients et leur validation par scan ;
- les ventes directes au comptoir ou sur le terrain ;
- les factures, avoirs et exports PDF ;
- les zones geographiques, tournees commerciales et livraisons ;
- les notifications email et certains traitements de reset mensuel ;
- les tableaux de bord, statistiques, cartes et banniere.

## Acteurs et responsabilites attendues

### Administrateur

L'administrateur pilote le parametrage global, les utilisateurs, les stocks, les commandes, les factures, les quotas, les limitations tarifaires, les zones et les tournees. Il peut voir les donnees globales.

### Revendeur

Le revendeur consulte son espace, met a jour son contact, cree des commandes, suit ses commandes, ses cartes, ses factures, ses bonus et ses quotas. La societe et l'adresse du compte restent gerees par l'administration. Il gere son adresse de livraison dans un champ texte discret du profil et choisit sa destination avant de confirmer une commande. La destination est figee avec la tentative de paiement puis la commande ; une modification ulterieure ne la change pas. Il ne doit jamais acceder aux donnees d'un autre revendeur. Voir `docs/shipping-addresses.md`.

### Commercial

Le commercial effectue des livraisons, gere des tournees et realise des ventes terrain pour des clients autorises. Il ne doit acceder qu'aux clients, commandes, tournees et ventes qui lui sont affectes ou explicitement autorises.

## Principes d'architecture

Les controleurs doivent rester fins. Leur role est de recevoir la requete, verifier les autorisations, deleguer le traitement et retourner une reponse.

La logique metier doit etre deplacee progressivement dans des services dedies, managers ou handlers, lorsque cela reduit la duplication et clarifie le comportement.

Les entites Doctrine doivent representer l'etat et les relations principales, sans devenir le seul endroit ou vivent les workflows metier.

Les regles d'autorisation doivent etre centralisees avec les roles Symfony, des voters et/ou des services d'autorisation. Les controles disperses par chaines de caracteres doivent etre remplaces progressivement.

Les chaines metier critiques doivent etre formalisees avec des enums ou constantes : statuts de commande, types de compte, statuts de facture, canaux de vente, statuts de tournee.

## Principes de securite

Tout endpoint qui lit ou modifie des donnees metier doit verifier l'authentification et l'autorisation cote serveur.

Les routes chargeant une ressource par id, code client, numero de commande ou numero de facture doivent verifier l'ownership ou le droit d'administration.

Les actions destructrices ou sensibles doivent utiliser une methode HTTP adaptee, un CSRF token lorsque l'action vient du navigateur, et une autorisation explicite.

Les secrets, mots de passe, DSN et cles applicatives ne doivent pas etre conserves dans des fichiers versionnes. Ils doivent etre externalises dans l'environnement ou le systeme de secrets Symfony.

Les API ne doivent pas exposer de listes globales d'utilisateurs, commandes, factures ou statistiques sans autorisation explicite.

## Principes de donnees

Les relations Doctrine doivent exprimer clairement qui possede quoi :

- une commande appartient a un client ;
- une facture appartient a un client ;
- une carte SIM reservee ou vendue doit conserver le client et le canal de vente ;
- une tournee appartient a un commercial et contient des clients affectes ;
- une zone regroupe des clients et peut etre liee a une tournee ;
- les quotas et limitations doivent etre reutilisables et coherents.

Les migrations doivent etre petites, relisibles et non destructrices par defaut. Toute suppression de donnees doit etre exceptionnelle, documentee et protegee.

Les montants, quantites et statuts doivent utiliser des types adaptes. Les nombres metier ne doivent pas etre stockes en chaine lorsque des entiers ou decimaux conviennent mieux.

## Principes de tests

Avant de refactoriser une zone sensible, il faut proteger le comportement actuel par des tests de non-regression.

Les tests prioritaires concernent :

- authentification et acces aux pages ;
- separation admin, revendeur, commercial ;
- ownership commandes, factures, tournees et cartes SIM ;
- creation de commande ;
- validation d'une commande par scan ;
- vente directe ;
- generation de facture ;
- import/migration de cartes SIM ;
- reset des usages et notifications ;
- routes API exposees au navigateur.

Un bug corrige doit recevoir un test lorsque c'est raisonnablement possible.

## Principes UX/UI

L'interface doit rester adaptee a une application de gestion professionnelle : claire, sobre, coherente, rapide et responsive.

Les pages doivent avoir un objectif clair, une action principale visible, des actions secondaires discretes, des messages de succes/erreur comprehensibles et des confirmations avant action destructive.

Les composants recurrents doivent etre harmonises : navigation, boutons, tableaux, filtres, formulaires, badges de statut, alertes, cartes statistiques et etats vides.

Les flashes serveur et notifications AJAX utilisent le centre commun `feedback.js` et les messages contextuels utilisent les styles de `feedback.css`. Les niveaux succes, erreur, avertissement et information ont les memes codes visuels. Les erreurs et avertissements globaux restent visibles jusqu'a fermeture ; les messages temporaires suspendent leur delai au survol, au focus et lorsque l'onglet est masque. Aucun retour visuel ne doit rejouer une mutation. Les controles, consignes de paiement et erreurs de champ restent dans leur contexte. Voir `docs/audit-notifications.md`.

Le design ne doit pas modifier les regles metier. Il doit rendre les workflows existants plus lisibles et plus fiables.

### Contrat des champs de formulaire

Tous les champs compatibles doivent utiliser le composant global a libelle flottant : champs texte, email, mot de passe, telephone, nombre, date, listes et zones de texte. Cette regle s'applique aux nouveaux ecrans comme aux formulaires existants modifies.

Le rendu doit obligatoirement passer par le theme Symfony `form/symboost_layout.html.twig` ou, pour un champ HTML manuel, par les classes `form-floating sb-field-floating`. Il est interdit de recreer localement un autre style de champ sans justification documentee.

Les cases a cocher, boutons radio, fichiers, plages, couleurs, champs caches et controles compacts integres dans un tableau conservent leur composant adapte. Ils restent soumis aux memes regles de focus, contraste, erreur et accessibilite.

Un champ metier sensible est verrouille en lecture par defaut. Sa modification exige une action explicite via un bouton icone nomme et accessible. Les informations d'entreprise obtenues depuis une API officielle sont egalement verrouillees en groupe et necessitent une icone de modification avec confirmation explicite. Le format, l'unicite, le CSRF et l'autorisation sont toujours verifies cote serveur ; le verrouillage visuel ne remplace jamais la securite metier.

### Contrat des actions asynchrones et des tableaux

Les noms et references associes a une fiche connue servent de raccourcis contextuels, avec une indication au survol et un nom accessible. Ces liens utilisent un identifiant fiable et respectent les droits du role et du proprietaire ; aucun rapprochement par nom ne doit inventer une relation. Les fiches AJAX proposent un retour a la fiche precedente par GET, sans rejouer une mutation ni perdre les protections des formulaires. Voir `docs/contextual-navigation.md`.

Toute action locale qui ne change pas de contexte fonctionnel doit etre executee en AJAX : activation ou desactivation d'un compte, changement de statut, suppression d'une ligne, validation unitaire, livraison, publication, mise a jour d'un indicateur ou operation equivalente. L'interface met a jour uniquement la zone concernee, affiche un retour de succes ou d'erreur accessible et desactive le controle pendant le traitement. Une confirmation explicite reste obligatoire pour les actions sensibles ou destructrices.

Les creations, editions et consultations internes utilisent les modales AJAX communes en plein ecran, sur ordinateur comme sur mobile ; les changements d'ecran utilisent Turbo et les listes independantes peuvent utiliser Turbo Frames. Les formulaires HTML, y compris la connexion, sont soumis sans rechargement complet. Les scanners, imports et autres workflows JSON conservent leurs controleurs specialises. Les telechargements sont declenches sans quitter l'ecran. Les confirmations restent obligatoires pour les actions sensibles ou destructrices. Les routes HTML conservent leur repli lorsque JavaScript est indisponible ; les controles CSRF, droits et regles metier restent executes cote serveur. Une mutation n'est jamais renvoyee automatiquement apres une erreur reseau.

Chaque tableau de donnees metier utilise le composant DataTable commun `sb-data-table`. Il fournit recherche, pagination, tri, libelles francais et etat vide. Le rendu reste responsive : sur petit ecran, les colonnes secondaires se replient dans le detail de ligne ou le tableau permet un defilement horizontal controle. Les tableaux de mise en page, e-mails, PDF et apercus techniques sont explicitement exclus.

Toute colonne d'actions de tableau utilise le groupe commun `sb-row-actions`, aligne a droite. Chaque action iconique utilise `sb-row-action` avec une zone cliquable carree stable de `40 x 40px`, une icone centree, un libelle accessible et une infobulle. Les boutons d'une meme ligne restent sur un axe unique, avec le meme espacement et sans decalage entre les lignes.

### Commandes revendeur et paiement Stripe

Le revendeur confirme une commande payante uniquement apres confirmation serveur du paiement Stripe. Le quota est reserve pendant le paiement puis consomme une seule fois ; le stock informatique ne bloque jamais la commande ni le paiement. Les prix, remises, noms et formats de chapelets sont figes au depart du paiement. Une commande a 0 EUR est confirmee directement, avec consommation normale du quota. Chaque commande issue de ce parcours produit une facture reglee et est exclue de la facturation mensuelle. Les reprises et notifications repetees ne creent aucun doublon. Une reservation est liberee uniquement apres verification de l'expiration/annulation chez Stripe, ou verification distante qu'aucune session n'a ete creee apres un echec reseau.

### Suivi des cartes facturees

Le formulaire des nouveaux paiements Stripe est integre dans l'espace revendeur et
limite aux cartes bancaires, avec Link desactive. Les nouveaux profils de creation
sont figes pour eviter tout changement de parametres d'idempotence sur une reprise.
Le mode d'affichage est fige avec la tentative pour ne pas modifier une requete
idempotente deja envoyee. Les anciennes sessions hebergees restent utilisables.
Le client secret est fourni uniquement au proprietaire, par POST avec CSRF et sans
cache ; la confirmation de commande et de facture reste exclusivement cote serveur.

Les colonnes de pointage et de livraison des factures sont reservees a l'administration. Le pointage et le paiement ne prouvent pas une livraison : la remise physique exige une confirmation explicite admin, cumulative et bornee aux cartes pointees. Les compteurs reposent sur un rattachement explicite facture-commande et deux projections SQL pour toute la liste. Les anciennes factures sans rattachement fiable restent non renseignees ; aucune correspondance n'est deduite des dates ou des montants. Ce suivi ne modifie jamais les montants et l'etat de paiement. Voir `docs/invoice-fulfilment.md`.

### Contrat de performance et de chargement

La validation des ventes terrain génère immédiatement une facture pour la
sélection confirmée par le commercial. Le mode de règlement et son encaissement
sont distincts ; un choix de mode ne prouve aucun paiement. La remise physique
peut être confirmée par le commercial uniquement pour ses propres ventes terrain.
La facture, le reçu idempotent et les états des ventes sont transactionnels et
exclus de la facturation mensuelle. Après une coupure, la reprise vérifie le reçu
et ne rejoue jamais automatiquement une mutation. Voir `docs/field-sale-invoicing.md`.

Le quota de chapelets offerts s’applique aux premiers scans de chaque type pour
chaque client et chaque tournée, y compris pour un type non réservé aux cadeaux.
La gratuité et le prix de référence sont figés au scan sous verrou du client.
Un scan payant utilisant des paliers de tournée affiche une indication tarifaire bleue et un bref reflet lumineux, sans confettis. Les portions et prix réellement appliqués sont conservés avec la vente pour rester consultables après rechargement et modification des tarifs. Les cadeaux gardent leur priorité et leur présentation ; une vente entièrement au catalogue ne porte pas cette indication.
Les factures séparent les lignes offertes à zéro des lignes payantes.
Les nouvelles lignes offertes conservent aussi la valeur HT figée au scan comme
remise de 100 %. Le détail et le PDF montrent cette valeur et la remise ; les
montants comptables HT/TVA/TTC restent nets et aucun avoir de tournée n’est créé.
Une valeur historique absente n’est jamais déduite du tarif actuel. Les documents
déjà émis ne sont pas recalculés.
Le compteur ne se réinitialise pas à la facturation ; seule une autre tournée ouvre un autre
quota. Les anciens scans sans tournée fiable ne sont pas réattribués par déduction.
Une vente terrain reste possible sans tournée active, au tarif catalogue normal,
sans cadeau ni consommation des paliers de tournée. Le client sans tournée
active est accessible via « Vente hors tournée » ; les affectations aux tournées
actives d’un autre commercial restent protégées. Les types exclusivement cadeaux
restent réservés aux tournées ; un type normal dont le prix est zéro reste vendu
à zéro sans être marqué comme cadeau de tournée.

Lorsqu’une tournée est active, la fin de la facturation terrain termine aussi la visite du client : date de visite,
état livré et retrait de la tournée sont enregistrés avec la facture, même si le
règlement reste à encaisser. Une vente supplémentaire non facturée garde la visite
ouverte. La dernière visite termine la tournée ; les finalisations de clients
distincts d’une même tournée sont sérialisées avant le verrou du client. Le reçu
conserve le résultat de cette visite : sa relecture ne touche jamais une nouvelle
affectation. Atteindre le quota cadeau pendant le scan ne termine pas la visite.
Voir `docs/tour-gifts.md`.
Les zones regroupent uniquement des revendeurs pour la generation des tournees. Un nouveau cycle global exige la cloture de toutes les tournees precedentes, y compris les terminees. La cloture et l'annulation globales sont transactionnelles, reservees a l'administration et bloquees par les ventes terrain non facturees. L'annulation libere les visites restantes sans inventer de livraison ni supprimer de vente ou de facture. Voir `docs/tour-management.md`.

La navigation applicative utilise Turbo lorsque le parcours reste dans l'application. La barre de progression native de Turbo signale les navigations qui depassent 500 ms, sans voile plein ecran ni flou. Ce seuil concerne uniquement l'indicateur : la requete et le rendu demarrent sans attente ajoutee. Les contenus riches peuvent employer un squelette local, mais jamais une page blanche ni un tableau vide sans etat de chargement explicite.

Chaque endpoint de tableau de bord, badge, compteur ou graphique retourne la plus petite donnee utile : `COUNT`, `GROUP BY`, projection ciblee ou pagination. Il est interdit d'hydrater une liste complete d'entites Doctrine pour calculer un compteur, une repartition ou une statistique. Les relations affichees en liste sont chargees de maniere explicite afin d'eviter les requetes N+1.

Les rafraichissements automatiques sont limites aux informations qui doivent etre actualisees. Ils sont suspendus lorsque l'onglet est masque, nettoyes a la sortie de la page et ne doivent jamais dupliquer un chargement deja rendu par le serveur. Toute requete AJAX gere un etat en cours, un succes, une erreur comprehensible et l'annulation de ses ecouteurs et temporisations.

Les bibliotheques JavaScript et CSS sont chargees seulement sur les ecrans qui les utilisent. Les dependances critiques doivent etre locales ou gerees par le pipeline de l'application ; une dependance distante ne peut etre conservee que si elle est justifiee, preconnectee et dispose d'un repli. Les images sont dimensionnees, compressees et chargees en lazy loading lorsqu'elles ne sont pas visibles au premier ecran.

Avant une evolution qui touche une liste volumineuse, une carte ou une vue de reporting, il faut verifier le nombre de requetes Doctrine, l'absence de N+1, le poids des assets et le comportement responsive. Les optimisations sont validees par les tests existants et documentees dans un audit lorsque le changement est transversal.

## Methode de refactoring

Chaque phase suit l'ordre suivant :

1. Comprendre le comportement actuel.
2. Identifier les dependances et les donnees touchees.
3. Ajouter ou renforcer les tests de non-regression.
4. Refactoriser avec un perimetre limite.
5. Relancer les tests et les verifications Symfony.
6. Documenter les changements et les risques restants.

Les gros refactorings transverses sont interdits tant que les routes et regles critiques ne sont pas couvertes par des tests.

## Definition of Done

Une modification est terminee lorsque :

- le comportement historique attendu est conserve ;
- les autorisations cote serveur sont verifiees ;
- les tests pertinents passent ;
- les routes et templates touches ont ete controles ;
- les migrations eventuelles sont relisibles et reversibles autant que possible ;
- les erreurs utilisateur sont comprehensibles ;
- la documentation ou le rapport de refactoring a ete mis a jour si la regle metier change.
