# Design System Symboost

Référence commune des interfaces, mise à jour le 12 décembre 2026. Le rouge, les surfaces blanches, les bordures fines et les accents pastel du pilotage des tournées s’appliquent aux espaces administration, revendeur, commercial et public.

## Organisation et cascade

- `assets/styles/design-system/tokens.css` : palette, typographie, espacements, rayons, ombres, dimensions communes et correspondances Bootstrap / `--sb-*`.
- `typography.css` : titres sémantiques et niveaux d’emphase.
- `components.css` : cartes, KPI, boutons, tableaux, formulaires, modales, badges et états.
- `layout.css` : compositions partagées et raccords avec les modules existants.
- `charts.css` : conteneurs, légendes et couleurs des SVG.
- `responsive.css` : adaptation et réduction des animations.
- `legacy-fragments.css` : anciens fragments conservés, sans styles injectés dans leurs templates.

L’import des tokens précède les feuilles des modules. Les primitives communes suivent celles-ci. AssetMapper précharge les feuilles référencées dans `assets/app.js`. Les modules conservent leurs grilles, géométries de scanner et états métier ; ils consomment les tokens et ne possèdent plus une palette indépendante. `checkout.css` reste chargé uniquement sur la page de paiement.

Les variables `--sb-color-*`, `--sb-radius*` et `--bs-*` sont reliées au thème : elles permettent de conserver les contrats des composants existants et des fragments Ajax. Pour changer la couleur ou la densité globale, commencer par les tokens, plutôt que d’ajouter des surcharges dans les pages.

## Typographie et densité

| Usage | Token / taille | Graisse |
|---|---|---|
| Titre de page H1 | `--app-font-xl` / 20 px | 600 |
| Section H2 | `--app-font-lg` / 17 px | 500 |
| Bloc H3 | `--app-font-md` / 15 px | 500 |
| Corps | `--app-font-base` / 14 px | 400 |
| Contrôle / bouton | `--app-font-control` / 13 px | 500 |
| Secondaire / légende | 11–12 px | 400–500 |
| KPI | `--app-font-kpi` / 26 px | 500 |

Les champs passent à 16 px sur mobile pour conserver leur lisibilité. Les champs flottants ont une hauteur commune de 48 px ; leur marge intérieure laisse la valeur complète visible. Les boutons ont une hauteur minimale de 36 px sur desktop et de 44 px sur mobile. Les actions de ligne conservent le contrat de 40 × 40 px.

Ne pas ajouter `fw-bold`, `fw-bolder`, `display-*`, un style inline de typographie ni une taille Bootstrap qui contredirait un titre sémantique. Les icônes décoratives et géométries des graphiques peuvent avoir des dimensions propres au module.

## Catalogue des classes

| Famille | Classes utilisées |
|---|---|
| Page | `app-page`, `app-page-header`, `app-page-title`, `app-page-subtitle`, `app-page-actions` |
| Section | `app-section`, `app-section-header`, `app-section-title`, `app-section-description`, `app-toolbar` |
| Carte | `app-card`, `app-card-header`, `app-card-title`, `app-card-subtitle`, `app-card-body`, `app-card-footer`, `app-card-compact`, `app-card-interactive`, `app-card-divider` |
| KPI | `app-kpi`, `app-kpi-grid`, `app-kpi-icon`, `app-kpi-copy`, `app-kpi-value`, `app-kpi-label`, `app-kpi-description`, `app-kpi-progress` et variantes `primary`, `success`, `warning`, `info`, `purple` |
| Graphique | `app-chart`, `app-chart-header`, `app-chart-title`, `app-chart-subtitle`, `app-chart-body`, `app-chart-legend`, `app-chart-value`, `app-chart-empty`, `app-chart-compact`, `app-chart-toolbar` |
| Bouton | `btn app-btn btn-primary`, `btn app-btn btn-secondary`, variantes Bootstrap, `app-btn-icon`, `app-btn-group` |
| Tableau | `app-table`, `app-table-toolbar`, `app-table-actions`, `app-table-filters`, `app-table-search`, `app-table-pagination`, `app-table-empty` |
| Formulaire | `app-form`, `app-form-section`, `app-form-label`, `app-form-control`, `app-form-select`, `app-form-help`, `app-form-error`, `app-form-actions` |
| Modale | `app-modal`, `app-modal-header`, `app-modal-title`, `app-modal-body`, `app-modal-footer`, `app-modal-confirm` |
| Retour / état | `app-badge` et variantes, `app-alert` et variantes, `app-empty-state`, `app-skeleton` |

Ces classes composent Bootstrap et les classes `sb-*` existantes. Elles ne remplacent pas les sélecteurs Stimulus, les identifiants, les attributs CSRF ou les conventions de navigation. Les variantes des statuts `sb-status-*` ont les mêmes couleurs que `app-badge-*`, y compris quand Twig construit la classe dynamiquement.

## Composants Twig

Les composants de `templates/components/ui/` acceptent du texte échappé et des paramètres simples :

| Composant | Paramètres principaux / blocs |
|---|---|
| `page_header.html.twig` | `title`, `description`, `eyebrow`, `icon`, `id`, `class` ; bloc `actions` |
| `section_header.html.twig` | `title`, `description`, `icon`, `id`, `class` ; bloc `actions` |
| `card.html.twig` | `title`, `id`, `class` ; blocs `content`, `actions`, `footer` |
| `kpi.html.twig` | `label`, `value`, `description`, `icon`, `tone`, `class`, `icon_class`, `value_class`, `href` facultatif ; bloc `extra`. Avec `href`, toute la carte devient un lien clavier accessible. |
| `chart.html.twig` | `title`, `id`, `target`, `icon`, `class` ; canvas et message accessibles |
| `badge.html.twig` | `label`, `tone`, `icon`, `class` |
| `button.html.twig` | `label`, `href`, `panel`, `variant`, `type`, `icon`, `title`, `disabled`, `class` |
| `toolbar.html.twig` | `label`, `class` ; bloc `content` |
| `confirm_modal.html.twig` | confirmation commune utilisée par `confirmAction` ; ne pas instancier plusieurs fois |

Les en-têtes existants passent par `partials/header_card.html.twig`, qui délègue au composant de page et conserve ses conditions de droits et d’actions. Les états vides, flashes, liens d’entités et paginations existants restent les points de mutualisation de leurs fonctions. Ne pas recréer une notification ou une confirmation par écran.

Exemple :

```twig
{% include 'components/ui/kpi.html.twig' with {
    label: 'Revendeurs à visiter', value: tour_metrics.clients,
    icon: 'bi-shop', tone: 'info'
} only %}
```

## Graphiques et données

`assets/lib/chart_theme.js` centralise les couleurs issues du CSS, la police, les axes, arrondis, formats français, échelles et animation du canvas natif existant. Le contrôleur `dashboard_charts` garde ses chargements, annulations, rafraîchissements et nettoyage. Il affiche un état de chargement explicite ; les anciennes valeurs aléatoires de prévisualisation sont supprimées. Les montants, dates et nombres peuvent utiliser `chartFormats`. L’apparence des champs Stripe reprend également les tokens via `paymentAppearance()` ; les champs bancaires restent à 16 px.

Le pilotage des tournées utilise des SVG rendus côté serveur et les mêmes primitives, sans bibliothèque supplémentaire. Le cercle représente `active / (active + awaiting)`. Les deux premiers KPI affichent la répartition des tournées ouvertes ; les deux derniers, la répartition des actions restantes `clients / (clients + unbilled)` et son complément. Ce sont des proportions, pas des objectifs de réalisation. Les infobulles et libellés accessibles précisent le dénominateur. Les cas zéro n’affichent ni division invalide ni données inventées.

Les graphiques exposent aussi leurs valeurs dans le texte et les libellés ARIA. Chart.js est présent dans les fichiers distribués mais n’est pas chargé par ces écrans ; ApexCharts et un nouveau framework n’ont pas été ajoutés.

## Tableaux, formulaires et Ajax

- Le configurateur DataTables commun reste dans `assets/app.js` : recherche, pagination, tri, français et détails responsive sont conservés.
- La première colonne informative reste visible sur mobile ; `data-sb-column-primary` sur un en-tête permet de désigner une autre identité, par exemple la référence d’une facture. Les actions et colonnes complémentaires restent accessibles dans le détail, ouvrable au clavier avec Entrée.
- Les tableaux portent `app-table` et gardent leur composant `sb-data-table` / initialisation commune. Les tableaux statiques, PDF et e-mails sont explicitement exclus de DataTables.
- Les champs passent par `form/symboost_layout.html.twig`. Pour les champs HTML manuels, utiliser `form-floating sb-field-floating`, un identifiant unique et un vrai `<label>`.
- Les champs sensibles et informations d’entreprise restent verrouillés par leurs contrôles existants. Un style désactivé ne remplace jamais les droits serveur.
- Les créations, éditions et consultations conservent les panneaux Ajax plein écran et le repli HTML. Aucune écriture n’est automatiquement rejouée après une coupure.
- Les flashes et retours contextuels restent gérés par `feedback.js` / `feedback.css`, avec succès, information, avertissement et erreur distincts.

## Accessibilité, responsive et exceptions

Les focus sont visibles, les actions iconiques conservent leurs libellés, les modales gardent leur gestion clavier et les animations respectent `prefers-reduced-motion`. Les contrôles ont été examinés aux largeurs 1920, 1440, 1280, 1024, 768, 430, 390 et 360 px. Voir l’audit pour le type exact de vérification effectué sur chaque route. Une vérification géométrique n’est pas une certification WCAG.

Les e-mails et le PDF de facture gardent leur style autonome nécessaire aux moteurs de messagerie et PDF. Les quatre styles inline restants dans les vues web servent uniquement à des géométries calculées de progression. Ils ne définissent pas de palette ni de typographie. Les illustrations SVG et icônes embarquées conservent leurs coordonnées propres.

## Page de référence et maintenance

En développement ou test, un administrateur peut ouvrir `/_ui/design-system`. La route n’existe pas en production et n’est pas exposée dans les menus clients. Elle utilise les composants réels, présente les états des champs, badges, cartes et confirmations et ne fabrique pas d’indicateurs métier.

Pour un nouvel écran : réutiliser ces composants, garder les conventions de sécurité et d’Ajax, puis ajouter sa route et ses vérifications à l’inventaire. Régénérer avec `php bin/ui-inventory.php`, `php bin/ui-smoke.php` (base de test en mémoire imposée), puis `python bin/ui-audit.py`. Les preuves visuelles et limites persistées sont dans `docs/UI_UX_VERIFICATION.json`.
