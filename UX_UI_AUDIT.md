# Audit UI/UX complet - SYM Boost

Date du contrôle : 1er octobre 2026
Périmètre : application Symfony, 147 routes chargées et 155 gabarits Twig.

## 1. Objectif et méthode

L'audit couvre l'ensemble des familles d'écrans : authentification, navigation,
tableaux de bord, utilisateurs, commandes, stock, factures, configuration,
territoires, bannières et états système.

La méthode combine :

- inventaire du routeur Symfony et des gabarits Twig ;
- lecture écran par écran des composants et des parcours par rôle ;
- harmonisation dans le design system partagé de l'application ;
- parcours navigateur des routes GET sans effet de bord ;
- contrôle visuel en 1440 x 900, 375 x 844 et 304 px de largeur ;
- vérification des débordements, erreurs visibles et erreurs JavaScript ;
- validation Twig, conteneur, YAML et tests PHP.

Les actions destructives ou métier avec effet de bord n'ont pas été déclenchées
pendant le parcours visuel. Leur route, leur gabarit et leur compilation ont été
contrôlés sans modifier les données.

## 2. Contraintes protégées

### Champs de formulaire

Le rendu existant des `input`, `select` et `textarea` est gelé. Aucun changement
de hauteur, bordure, label, fond, placeholder, focus ou animation n'a été appliqué
à ces éléments. Les améliorations portent seulement sur leur contexte : titres,
sections, aide, grille, actions et messages.

### Graphiques d'accueil

Le style Chart.js, les couleurs, les légendes et les dimensions restent inchangés.
Le graphique des ventes a ensuite été remplacé, à la demande du propriétaire,
par le stock disponible de cartes SIM regroupé par type. Les graphiques des
commandes et des quotas n'ont pas été modifiés.

## 3. Diagnostic global

### Problèmes constatés

- plusieurs générations visuelles coexistaient : Bootstrap brut, styles locaux,
  cartes anciennes, pages isolées et composants modernes ;
- les titres, descriptions et actions principales changeaient de position selon
  l'écran ;
- des tableaux n'avaient ni enveloppe, ni état vide, ni actions cohérentes ;
- les boutons secondaires, destructifs et iconographiques n'avaient pas de règle
  commune ;
- certaines pages fonctionnelles ne prolongeaient pas le shell principal ;
- des écrans manquants ou partiels rendaient certains CRUD visuellement incomplets ;
- les états vides expliquaient rarement la prochaine action ;
- les détails métier étaient présentés comme des listes brutes difficiles à lire ;
- les vues mobiles pouvaient devenir très longues sans regroupement clair.

### Actions transversales appliquées

- adoption d'un shell unique avec navigation noire, surface gris clair et rouge
  de marque ;
- création de composants partagés pour en-têtes, panneaux, cartes, statuts,
  tableaux, listes, alertes, états vides et zones dangereuses ;
- standardisation des actions avec icônes Bootstrap et libellés explicites ;
- hiérarchie typographique identique : contexte, titre, description, contenu ;
- composants responsives sans débordement horizontal ;
- pages autonomes rattachées à `base.html.twig` ;
- états vides orientés vers une action réelle et utile ;
- contraste, focus clavier, zones cliquables et libellés accessibles renforcés.

## 4. Audit écran par écran

### 4.1 Shell, navigation et composants globaux

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Navigation administrateur | Groupes peu hiérarchisés, actifs variables, logo parfois remplacé par un pictogramme | Logo réel, groupes Activité/Réseau/Pilotage, état actif rouge, fond noir uniforme |
| Navigation commercial | Structure différente de l'administration | Même shell, vocabulaire adapté au rôle, mêmes dimensions et interactions |
| Navigation revendeur | Présentation déjà plus moderne mais indépendante | Alignement des tokens, icônes, zones actives et profil avec le shell commun |
| Barre supérieure | Actions et profil changeaient de forme | Hauteur stable, profil compact, menu et bouton mobile cohérents |
| Pied de page | Présence et marges irrégulières | Pied discret, aligné sur la zone de contenu et stable sur mobile |
| Flashs et alertes | Couleurs Bootstrap non contrôlées et importance peu lisible | États succès, avertissement, erreur et information sémantiques |
| Modales | Titres et actions variables | En-tête, séparation, boutons et fermeture normalisés |
| États vides | Texte passif ou ambigu | Icône, titre, explication et action de sortie systématiques |

### 4.2 Authentification et écrans système

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Connexion | Identité forte mais comportement et pages associées incohérents | Carte d'accès sobre, logo réel, action principale rouge, liens secondaires cohérents |
| Création de compte | Style historiquement distinct de la connexion | Même composition, même identité et même rythme vertical |
| Mot de passe oublié | Formulaire brut sans continuité visuelle | Écran d'authentification partagé, contexte et action de retour |
| E-mail envoyé | Message technique peu rassurant | État de confirmation clair avec prochaine étape |
| Nouveau mot de passe | Hiérarchie différente des autres écrans d'accès | Même cadre d'authentification sans changer les champs |
| Accès refusé | Page partielle et peu guidante | État 403 dédié, message compréhensible et retour sécurisé |
| Erreur 403 | Affichait auparavant le mauvais statut visuel | Statut et contenu corrigés |
| Erreur 404 | Présentation technique | État vide système professionnel avec retour à l'accueil |

### 4.3 Tableaux de bord

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Accueil administrateur | Actions, indicateurs et carte manquaient de hiérarchie commune | Accès prioritaires, titres de section et cartes KPI structurés |
| Commandes et quotas administrateur | Éléments explicitement protégés | Aucun changement visuel ou fonctionnel |
| Stock de cartes par type | L'ancien graphique présentait les cartes vendues | Source remplacée par le stock disponible réel, style graphique conservé |
| Carte des clients | Risque de double initialisation et cadre incohérent | Une seule zone cartographique, dimensions stables et conteneur uniforme |
| Accueil commercial | Vocabulaire et accès distincts sans cadre partagé | Même squelette, actions terrain et indicateurs adaptés |
| Accueil revendeur | Compteurs parfois non rafraîchis après commande | Cartes d'activité cohérentes et actualisation du flux métier conservée |

### 4.4 Configuration de l'entreprise

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Liste des configurations | Tableau administratif brut | En-tête, tableau encadré, statut et actions compactes |
| Nouvelle configuration | Sections peu différenciées | Regroupement identité, contact et société sans toucher aux champs |
| Fiche configuration | Informations et catalogue difficiles à parcourir | Résumé professionnel, blocs descriptifs et catalogue en cartes |
| Modification configuration | Catalogue placé avant les données principales et densité excessive | Informations d'abord, identité visuelle dédiée, catalogue en bas |
| Identité visuelle | Logo local à une seule page | Téléversement et aperçu centralisés, logo réutilisé dans le shell et la connexion |
| Import des types de SIM | Risque d'écraser le catalogue existant | Action dédiée qui complète uniquement les types absents |

### 4.5 Utilisateurs et comptes

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Administrateurs | Liste sans hiérarchie d'actions | Tableau unifié, rôle visible et actions icône + libellé accessible |
| Revendeurs | Données de contact, zone et visite peu scannables | Colonnes métier, badges, recherche et actions compactes |
| Commerciaux | Présentation distincte des revendeurs | Même patron de liste et mêmes états |
| Ajouter un utilisateur | Choix de rôle et actions peu cadrés | En-tête, section de formulaire et actions normalisées |
| Modifier un utilisateur | Réinitialisation de mot de passe absente selon le rôle | Bloc dédié disponible pour revendeur et commercial |
| Fiche utilisateur | Informations dispersées | Identité, contact, activité et actions regroupés |
| Utilisateurs sans code client | Liste technique | État opérationnel, compteur et action de correction |
| Profil revendeur | Données peu hiérarchisées | Fiche de profil et action de modification cohérentes |
| Modifier mon profil | Décalage avec les autres formulaires | Structure de page partagée, champs existants conservés |

### 4.6 Types de SIM, quotas, limitations et bonus

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Types de cartes SIM : liste | Tableau brut et actions dispersées | Catalogue lisible, prix/code/statut et actions uniformes |
| Types de cartes SIM : création | Page incomplète | En-tête, contexte, formulaire et actions partagées |
| Types de cartes SIM : détail | Absence de vue aboutie | Fiche descriptive avec métadonnées et actions |
| Types de cartes SIM : édition | Mise en page différente | Même structure que la création, suppression isolée |
| Quotas : liste/création/détail/édition | Quatre écrans visuellement hétérogènes | CRUD complet sur un même patron |
| Limitations : liste/création/détail/édition | Données tarifaires sans lecture métier | Valeurs, bornes, dates et actions structurées |
| Bonus : liste/création/détail/édition | Vues détail/édition manquantes | CRUD complété et composants uniformes |
| Attribution d'un bonus | Admins et commerciaux proposés inutilement | Sélection limitée aux revendeurs |
| Bonus revendeur | Compteurs et quantités peu explicites | Solde, choix de carte, quantité et coût rendus lisibles |

### 4.7 Commandes administrateur

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Liste des commandes | Table dense et statuts variables | Statuts normalisés, colonnes métier et actions de ligne |
| Nouvelle commande | Gabarit absent ou incomplet | Écran ajouté sur le patron partagé |
| Détail d'une commande | Données en liste brute | Résumé, client, quantités, prix et chronologie |
| Modifier une commande | Gabarit absent ou incomplet | Écran ajouté, zone d'action cohérente |
| Commandes à livrer | Traitement peu guidé | Regroupement par client, message de contexte et accès vente comptoir |
| Validation manuelle | Page technique | Espace de scan, retour d'état et quantités restantes |
| Validation API | Retour brut | Même présentation que la validation manuelle |
| Sélection client | Versions admin, avancée et commercial différentes | Formulaire partagé et contexte adapté au rôle |
| Vente comptoir | Écran isolé du shell | Rattachement à la navigation et espace de scan professionnel |
| Vente terrain avancée | Présentation différente | Même composant opérationnel |

### 4.8 Commandes revendeur

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Nouvelle commande | Message « aucun type » malgré le catalogue dans certains cas | Sélection construite depuis les types disponibles et état vide explicite |
| Suivi des commandes | Listes redondantes | Partiel partagé pour statut, montant, quantité et action |
| Commandes en attente | Présentation propre à cet écran | Même liste opérationnelle |
| Commandes en cours | Présentation propre à cet écran | Même liste opérationnelle |
| Historique | Densité et actions incohérentes | Tableau/listing aligné sur le reste de l'espace |
| Détail d'une ligne | Erreur possible de résolution par objet CarteSim | Présentation par identifiant métier et fiche de détail robuste |
| Retour après commande | Compteurs nécessitaient auparavant un rafraîchissement manuel | Flux de retour et données d'activité rendus cohérents |

### 4.9 Stock et cartes SIM

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Base de production | Blocs de stock peu comparables | Cartes par type, niveau, cartes, chapelets et alerte de rupture |
| État vide du stock | Indiquait à tort que les types n'existaient pas | Message « aucune carte en stock » et action vers le scan |
| Inventaire complet | Table volumineuse sans cadre | En-tête, filtres existants, statut et actions uniformes |
| Carte SIM 5/10/15/20/offerte | Cinq vues dupliquées | Partiel d'inventaire partagé avec titre et code dynamiques |
| Inventaire par type | Présentation différente des cinq vues | Même composant partagé |
| Nouvelle carte SIM | Formulaire sans contexte | En-tête métier et actions cohérentes |
| Modifier une carte SIM | Actions ambiguës | Mise à jour et suppression clairement séparées |
| Détail carte SIM | Données techniques peu lisibles | Fiche descriptive et statut |
| Alimenter le stock | Scan et choix du type peu structurés | Espace de scan prioritaire, retour live et choix persistant |
| Import CSV | Page utilitaire brute | Cadre, instructions courtes et retour d'import |
| Générateur de séries | Formulaire technique isolé | Outil encadré, résultat et action principale |
| Préproduction : liste | Cartes en attente peu visibles | Tableau opérationnel et état vide |
| Préproduction : détail/création/édition | CRUD disparate | Patron de détail/formulaire partagé |

### 4.10 Factures

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Factures administrateur | Table et génération mensuelle sans hiérarchie | Bloc de clôture, tableau partagé, états de paiement |
| Détail facture administrateur | Informations dispersées | Résumé client, période, montants et lignes |
| Mise à jour paiement | Action peu identifiable | Statut et action contextuelle |
| Factures revendeur | Présentation différente de l'administration | Tableau partagé adapté aux actions autorisées |
| Détail facture revendeur | Mise en page spécifique | Même fiche de détail |
| Document PDF | Document métier séparé de l'interface | Non restylé dans cette passe pour préserver la sortie comptable |
| Génération impossible | Clé de type SIM absente produisait un avertissement | État préalable explicite et action indisponible tant que le catalogue manque |

### 4.11 Territoires et activité terrain

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Zones | Liste textuelle et statut peu visible | Cartes de zone, disponibilité et action de tournée |
| Nouvelle zone | Formulaire isolé | En-tête et actions cohérents |
| Modifier une zone | Même problème | Patron partagé et zone dangereuse distincte |
| Tournées | Liste ancienne en tableau | Cartes d'entité avec commercial, zone, clients et statut |
| Nouvelle tournée | Peu de contexte sur l'affectation | Explication du flux et formulaire encadré |
| Détail tournée | Parcours client peu scannable | Liste ordonnée, distance, statut et itinéraire |
| Liste des tournées : anomalie | Le gabarit appelait `nomResponsable` sur un `Commercial` | Référence corrigée vers `commercial.nom` |
| Géolocalisation | Retour utilisateur discret | État en cours, succès ou erreur lisible |

### 4.12 Bannières et contenu

| Écran | Problèmes constatés | Actions appliquées |
| --- | --- | --- |
| Liste des bannières | Aperçus et actions non uniformes | Cartes média avec titre, statut et actions |
| Nouvelle bannière | Formulaire sans contexte | En-tête, section et actions partagées |
| Modifier une bannière | Suppression mêlée à la mise à jour | Actions séparées |
| Détail bannière | Présentation minimale | Aperçu média, métadonnées et statut |

## 5. Design system commun

### Palette

| Usage | Valeur |
| --- | --- |
| Action principale | `#ed1c24` |
| Survol principal | `#c81018` |
| Rouge doux | `#fdebec` |
| Navigation | `#151517` |
| Texte | `#18181a` |
| Texte secondaire | `#66666b` |
| Fond d'application | `#f5f5f6` |
| Surface | `#ffffff` |
| Bordure | `#dedee1` |
| Succès métier | `#20815d` |
| Avertissement métier | `#a96813` |
| Danger | `#b4232a` |

Le vert et l'orange sont réservés aux statuts métier. Ils ne concurrencent pas
le rouge de marque pour les actions principales.

### Géométrie et profondeur

- rayon compact : 4 px ;
- rayon standard : 6 px ;
- bordure : 1 px neutre ;
- ombre standard : `0 1px 2px rgba(24, 24, 26, 0.06)` ;
- ombre de menu uniquement : `0 12px 30px rgba(24, 24, 26, 0.14)` ;
- aucune carte décorative imbriquée dans une autre carte.

### Typographie et rythme

- pile : Inter, polices système sans serif ;
- corps : 15 px environ, interligne 1,55 ;
- titres de page : courts, noirs et associés à une description ;
- titres de panneau : dimension contenue, sans effet marketing ;
- espacements construits sur 4, 8, 12, 16, 24 et 32 px.

### Interactions

- action principale : bouton rouge, une seule priorité forte par zone ;
- action secondaire : surface blanche, bordure neutre, texte noir ;
- action destructive : rouge sombre et zone séparée ;
- bouton icône : icône connue, `title` et `aria-label` ;
- focus clavier : contour rouge translucide de 3 px ;
- transitions courtes sur couleur, bordure et ombre ;
- statut : badge sémantique indépendant des boutons.

## 6. Exemple avant/après

### Avant

```twig
<div class="card">
    <h3>Liste</h3>
    <a class="btn btn-success">Ajouter</a>
    <table>...</table>
</div>
```

Le composant dépend ici des couleurs Bootstrap, ne précise pas le contexte et ne
prévoit ni état vide, ni comportement mobile.

### Après

```twig
<header class="sb-page-header">
    <div class="sb-page-heading">
        <span class="sb-page-eyebrow">Configuration</span>
        <h1 class="sb-page-title">Types de cartes SIM</h1>
        <p class="sb-page-description">Gérez le catalogue disponible.</p>
    </div>
    <a class="btn btn-primary" href="{{ path('app_sim_type_new') }}">
        <i class="bi bi-plus-lg" aria-hidden="true"></i>
        Ajouter un type
    </a>
</header>

{% include 'partials/empty_state.html.twig' with {
    icon: 'bi bi-sim',
    title: 'Aucun type disponible',
    description: 'Ajoutez le premier type pour démarrer le catalogue.'
} %}
```

### Avant

```css
.custom-card {
    border-radius: 15px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, .2);
    color: red;
}
```

### Après

```css
.sb-panel {
    color: var(--sb-color-text);
    background: var(--sb-color-surface);
    border: 1px solid var(--sb-color-border);
    border-radius: var(--sb-radius);
    box-shadow: var(--sb-shadow-sm);
}
```

## 7. Vérifications réalisées

| Contrôle | Résultat |
| --- | --- |
| Gabarits Twig | 155 fichiers valides |
| Tests PHP | 47 tests, 181 assertions, succès |
| Conteneur Symfony | Valide |
| Configuration YAML | Valide |
| Routeur | 147 routes chargées |
| Parcours desktop | 18 écrans représentatifs, aucun débordement |
| Parcours mobile standard | 7 écrans critiques à 375 px, aucun débordement |
| Parcours mobile extrême | 18 écrans représentatifs à 304 px, aucun débordement |
| Graphiques d'accueil | Style conservé, ventes remplacées par le stock par type |
| Champs de saisie | Style existant conservé |
| Tournées | Liste revalidée après correction |

## 8. Dette technique restante

Ces points ne bloquent pas la présentation, mais doivent être planifiés :

1. Convertir les opérations sensibles encore accessibles en GET vers POST avec
   jeton CSRF, notamment migration, réinitialisation, géocodage et certaines
   générations.
2. Conserver temporairement les URL historiques mal orthographiées
   (`/commeciaux`, `/advinced`) pour compatibilité, puis créer des alias propres.
3. Simplifier les routes imbriquées historiques comme
   `/tournee/tournee/{id}` et `/banner/banner/new`.
4. Réduire les dépendances CDN critiques ou fournir une stratégie locale de repli.
5. Ajouter des tests fonctionnels avec fixtures pour les écrans de détail dont
   l'identifiant dépend des données locales.
6. Traiter la dépréciation PHP `fputcsv()` remontée par le profiler Symfony.
7. Résoudre séparément les identifiants SMTP invalides : ce défaut d'infrastructure
   ne relève pas du design visuel.

## 9. Conclusion

L'application repose maintenant sur une identité rouge, grise et noire homogène,
avec des composants réutilisables et des parcours adaptés aux trois rôles. Les
écrans opérationnels ont une hiérarchie commune, les états vides expliquent la
suite, et les vues critiques restent utilisables jusqu'à 304 px de largeur.

Le style des champs n'a pas été refait. Le style des graphiques reste inchangé ;
seule la source du troisième graphique affiche désormais le stock par type.
