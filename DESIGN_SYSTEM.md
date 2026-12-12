> Référence actuelle : [Design System global](docs/DESIGN_SYSTEM.md). Les conventions ci-dessous décrivent le socle historique ; les tokens et composants actuels du document lié font référence pour les nouveaux écrans.

# Design system - SYM Boost

## 1. Intention

SYM Boost doit évoquer un outil de pilotage télécom fiable : précis, rapide à scanner et discret. Son identité repose sur le rouge du logo pour les actions et sur le noir pour la structure de l'application. Les surfaces restent claires et les couleurs sémantiques sont réservées aux statuts.

Principes :

- une action principale visible par page ;
- une hiérarchie obtenue par l'espace et la typographie, pas par l'accumulation de cadres ;
- des cartes uniquement pour les objets ou outils réellement encadrés ;
- une densité adaptée aux usages métier ;
- le même statut conserve toujours le même nom et la même couleur.

## 2. Couleurs

| Token | Valeur | Usage |
| --- | --- | --- |
| `--sb-color-primary` | `#ed1c24` | Action principale, liens et focus |
| `--sb-color-primary-hover` | `#c81018` | Survol et état pressé |
| `--sb-color-brand` | `#ed1c24` | Rouge officiel du logo SYM |
| `--sb-sidebar-bg` | `#151517` | Navigation, aplats structurants |
| `--sb-color-canvas` | `#f5f5f6` | Fond d'application |
| `--sb-color-surface` | `#ffffff` | Panneaux, menus, formulaires |
| `--sb-color-surface-muted` | `#f7f7f8` | En-têtes de table, zones secondaires |
| `--sb-color-text` | `#18181a` | Texte principal |
| `--sb-color-text-muted` | `#66666b` | Métadonnées et aide |
| `--sb-color-border` | `#dedee1` | Séparateurs et contours |
| `--sb-color-success` | `#20815d` | Succès, actif, terminé |
| `--sb-color-warning` | `#a96813` | Attention, en attente |
| `--sb-color-danger` | `#b4232a` | Erreur et suppression uniquement |
| `--sb-color-info` | `#54545a` | Information neutre, en cours |

Le ratio de contraste visé est au minimum 4,5:1 pour le texte courant. Une couleur ne doit jamais être le seul indicateur d'un état : elle est accompagnée d'un libellé et, si utile, d'une icône.

## 3. Typographie

Police : pile système `Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`.

| Style | Taille | Graisse | Usage |
| --- | --- | --- | --- |
| Titre page | `1.625rem` | 700 | Un seul H1 par page |
| Titre section | `1.125rem` | 700 | H2/H3 de panneaux |
| Titre carte | `0.9375rem` | 700 | Objet répété ou outil |
| Corps | `0.9375rem` | 400 | Texte et données |
| Petit | `0.8125rem` | 500 | Aide, métadonnées |
| KPI | `1.75rem` | 700 | Valeur synthétique |

Les titres ne sont pas mis en capitales automatiquement. L'espacement des lettres reste à zéro.

## 4. Espacements et dimensions

Échelle : `4, 8, 12, 16, 24, 32, 40, 48 px`.

- hauteur minimale bouton/champ : `44px` ;
- zone cliquable icône : `40 x 40px` ;
- sidebar : `264px` ;
- contenu large : `1440px` maximum ;
- rayon standard : `6px` ;
- rayon compact : `4px` ;
- ombre : légère, réservée aux menus flottants et panneaux importants.

## 5. Composants

### Shell d'application

Sidebar fixe sur grand écran, topbar légère et offcanvas sur mobile. Les groupes reflètent les domaines métier. La page active a un fond, une barre d'accent et `aria-current="page"`.

### Page header

Contient le titre, un contexte court facultatif et au plus une action principale visible. Les actions secondaires sont regroupées dans la zone de contenu.

### Boutons

- `primary` : enregistrer, créer, continuer ;
- `secondary` ou outline : retour, annuler, action secondaire ;
- `danger` : suppression ou action irréversible ;
- icône seule : actions compactes de tableau, avec `aria-label` et tooltip. Elles utilisent un rendu ghost sans fond permanent ; une teinte sémantique et un fond léger au survol signalent l'action.

### Cartes et panneaux

Rayon 6px, bordure légère et ombre minimale. Une carte ne doit pas être placée dans une autre carte. Les sections de page restent sans cadre sauf si elles représentent un objet distinct.

### Tableaux

Le tableau est placé dans `.table-shell` et `.table-responsive`. En-tête sur surface atténuée, libellés courts, nombres alignés à droite et actions regroupées. Les actions de ligne utilisent systématiquement `.sb-row-actions` dans une colonne alignée à droite : chaque icône est un bouton carré `40 x 40px`, centré, avec un espacement constant, afin que les actions restent exactement sur le même axe d’une ligne à l’autre. Sur mobile, les premières migrations utilisent un défilement contrôlé ; les tables prioritaires seront ensuite converties en cartes structurées.

### Formulaires

Le composant standard utilise un libellé flottant dans le contour du contrôle. Il est produit automatiquement par le thème Symfony `form/symboost_layout.html.twig`; les champs HTML manuels utilisent `form-floating sb-field-floating`. La grille passe de deux colonnes à une colonne sous 768px et les erreurs restent immédiatement après le champ.

Les checkbox, radios, fichiers, plages, couleurs et contrôles compacts de tableau gardent leur présentation spécialisée. Un champ sensible est en lecture seule par défaut et ne devient modifiable qu’après une action explicite sur un bouton icône accessible.

### Badges

- `status-success` : actif, validé, terminé, payé ;
- `status-warning` : en attente, à traiter ;
- `status-info` : en cours ;
- `status-danger` : annulé, erreur, impayé ;
- `status-neutral` : archivé, indéfini.

### Alertes et feedback

Les flash messages restent visibles jusqu'à fermeture ou disparition temporisée, avec rôle ARIA, icône et texte lisible. Un bouton soumis passe en état occupé sans modifier les données envoyées. Les composants asynchrones affichent `Chargement`, `Vide` ou `Erreur` dans leur propre zone.

### Empty state

Icône simple, titre factuel, une phrase d'aide et une action uniquement si elle est autorisée dans le contexte.

### Modales

Largeur adaptée au contenu, titre explicite, fermeture accessible, action secondaire à gauche et action principale à droite. Les formulaires longs restent des pages dédiées.

## 6. Responsive

| Largeur | Comportement |
| --- | --- |
| `< 576px` | Navigation offcanvas, actions pleine largeur si nécessaire, grilles en une colonne |
| `576-767px` | Deux colonnes seulement pour les petits KPI, formulaires en une colonne |
| `768-1199px` | Contenu compact, tableaux défilants, sidebar offcanvas |
| `>= 1200px` | Sidebar fixe, grilles métier complètes, largeur de lecture bornée |

Les tailles de texte ne dépendent pas de la largeur du viewport.

## 7. Accessibilité

- focus clavier visible sur chaque contrôle ;
- `aria-current` pour la navigation active ;
- `aria-label` sur les boutons icône ;
- labels reliés aux champs ;
- texte alternatif utile sur les images ;
- respect de `prefers-reduced-motion` ;
- aucune information portée uniquement par la couleur ;
- ordre DOM identique à l'ordre de lecture visuel.

## 8. Architecture CSS

La feuille `assets/styles/app.css` suit cet ordre :

1. tokens ;
2. reset et typographie ;
3. shell ;
4. composants ;
5. pages ;
6. responsive ;
7. préférences d'accessibilité.

Les nouvelles pages utilisent les classes `sb-*` pour les composants propres au produit et conservent les utilitaires Bootstrap pour les ajustements ponctuels. Les styles inline sont retirés au fil des migrations.
