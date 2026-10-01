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

Le revendeur consulte son espace, complete son profil, cree des commandes, suit ses commandes, ses cartes, ses factures, ses bonus et ses quotas. Il ne doit jamais acceder aux donnees d'un autre revendeur.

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

Le design ne doit pas modifier les regles metier. Il doit rendre les workflows existants plus lisibles et plus fiables.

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

