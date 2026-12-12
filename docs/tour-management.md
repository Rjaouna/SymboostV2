# Pilotage des tournées et zones de revendeurs

Les zones regroupent des revendeurs. Le commercial est affecté à la tournée, sans créer d’affectation permanente du commercial à une zone.

Les formulaires globaux conservent une empreinte du cycle affiché (dernier identifiant de tournée, nombre de tournées ouvertes et terminées). Le serveur la revérifie sous verrou avant d’écrire. Un ancien formulaire ne peut donc ni annuler un cycle créé depuis, ni relancer une ancienne génération après sa clôture ; il demande une actualisation.

## Tableau de bord et navigation

L’administration affiche les tournées en cours, les tournées terminées à clôturer, les revendeurs restant à visiter, les ventes terrain restant à facturer, le nombre de commerciaux mobilisés et de zones. Ces indicateurs utilisent des projections SQL, sans hydratation des collections pour les compter.

Le bloc « Pilotage des tournées » reprend le visuel client avec quatre cartes colorées, un anneau des tournées ouvertes et un histogramme des actions restantes. Les pourcentages des deux premières cartes représentent la part des tournées ouvertes ; les deux autres représentent la répartition des actions restantes entre visites et facturation. Ce sont des proportions, sans objectif ou progression inventé. Les graphiques SVG sont rendus avec les valeurs serveur et remplacés avec le bloc AJAX, sans requête ni bibliothèque graphique supplémentaire. Les états vides affichent zéro et restent lisibles.

Les zones présentent le nombre de revendeurs rattachés, le nombre de comptes activés et la tournée ouverte éventuelle. La fiche de zone contient uniquement ses revendeurs, avec recherche et pagination de 20 lignes, ainsi que des raccourcis vers leurs fiches. Le nom et le périmètre restent modifiables dans les formulaires Symfony communs.

## Génération d’un cycle

- Une tournée ouverte inclut une tournée terminée en attente de clôture. Aucune génération globale n’est autorisée tant qu’il en reste une.
- Le récapitulatif prépare une tournée par zone contenant des revendeurs activés : type Revendeur, compte vérifié et code client présent. Les administrateurs et commerciaux rattachés par erreur à une zone ne deviennent jamais clients d’une tournée.
- Le dernier commercial disponible de chaque zone est proposé ; les nouvelles zones sont réparties selon le nombre de revendeurs. L’administrateur peut ajuster chaque commercial avant confirmation.
- Le serveur vérifie de nouveau toutes les zones, les comptes, les effectifs et les commerciaux. Une prévisualisation périmée ou une affectation existante bloque le cycle entier.
- La création manuelle utilise les mêmes verrous et les mêmes règles d’éligibilité.

## Clôture et annulation

La clôture normale conserve une tournée terminée et libère sa zone. La clôture globale traite les tournées terminées uniquement. L’annulation globale clôture aussi les tournées incomplètes et libère leurs visites restantes, sans modifier la date de dernière visite ni transformer un client non visité en client livré. Les ventes et les factures sont conservées. Une tournée clôturée incomplète apparaît comme annulée et n’est pas comptée comme active ni comme terminée.

Les ventes terrain non facturées, y compris les anciens scans liés au client sans tournée explicite, bloquent la clôture ou l’annulation de la tournée concernée. Une erreur annule la transaction globale entière : aucun cycle n’est partiellement clôturé. Une reprise ne libère jamais une zone déjà réaffectée.

Le mutex global `tour_planning_lock` sérialise génération, création et clôture. La finalisation prend ensuite le mutex des visites, les verrous clients puis le verrou de la tournée. La lecture verrouillée des ventes détecte aussi un scan qui vient de se terminer pendant l’attente d’un verrou client. Les scanners ne prennent pas le mutex global.

## AJAX, accès et déploiement

Les mutations utilisent POST et CSRF, avec confirmation explicite pour les opérations globales. La génération et les actions globales sont réservées à l’administration. Les fiches commerciales conservent leur filtre de propriétaire. Les réponses HTML et les redirections sont traitées par l’espace AJAX commun ; aucune mutation n’est rejouée automatiquement. Après une action locale, la fiche et sa liste d’origine sont rafraîchies par GET ; la liste déjà renvoyée par la redirection est réutilisée lorsqu’elle correspond à la fiche. Sur l’accueil admin, seul le bloc tournées est remplacé, sans recharger les graphiques. Une erreur de rafraîchissement est signalée comme avertissement après enregistrement, sans prétendre que la mutation a échoué. Les flashes utilisent le centre de notifications commun.

La migration additive `DoctrineMigrations\Version20261212120000` crée le mutex et ajoute le texte libre des adresses de livraison. Elle ne modifie ni les tournées existantes ni les anciennes adresses. L’appliquer avant utilisation, puis recompiler les assets en production.
