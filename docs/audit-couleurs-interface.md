# Audit des couleurs de l’interface — 29 octobre 2026

## Constat

La charte définit déjà les actions principales en rouge `#ed1c24`, leur survol en rouge foncé `#c81018` et les informations en gris. Le thème Bootstrap n’était cependant remplacé que partiellement.

Le défaut a été reproduit dans le navigateur sur « Vérifier ma commande » : désactivé, son fond et sa bordure étaient `rgb(13, 110, 253)` (`#0d6efd`). Son halo de focus utilisait encore `49,132,253`. Le même composant équipe notamment les formulaires, les bonus et la programmation des cadeaux.

Les boutons à contour conservaient également un fond bleu pour l’état actif. Des liens de factures et de tournées, des badges et des pictogrammes utilisaient des couleurs bleues écrites directement dans les styles, malgré les variables grises du thème.

## Corrections

Les règles sont centralisées dans `assets/styles/app.css` :

| Usage | Couleurs retenues |
| --- | --- |
| Action principale | Blanc sur rouge `#ed1c24` |
| Survol, appui et bouton sélectionné | Rouge foncé `#c81018` |
| Bouton désactivé | Texte `#66666b`, fond `#e3e3e5`, bordure `#d5d5d8` |
| Action secondaire | Blanc et gris, texte sombre |
| Focus d’une action principale | Halo rouge |
| Lien d’action | Rouge ; rouge foncé au survol |
| Information | Gris `#54545a` sur fond neutre `#f0f0f2` |

Les variantes principales, à contour, liens et informations couvrent leurs états normal, survolé, actif, désactivé et focus. Les boutons de fermeture et les entrées de menu actives utilisent aussi le thème. Les liens désactivés restent sans fond, avec un texte gris.

Les pictogrammes de documents et de livraison des espaces revendeur et commercial reprennent les variables neutres. Les anciens accents bleus des statuts informatifs, références de facturation, indicateurs et tournées sont remplacés par les couleurs communes. Les alertes informatives passent au gris, les alertes principales au rose, la progression d’import au rouge et le focus des interrupteurs au rouge. Le vert de succès et les couleurs d’avertissement et d’erreur gardent leur fonction.

Les attributs `disabled`, les validations, quotas, confirmations et protections serveur ne changent pas.

## Vérification

- Contrôle des couleurs réellement calculées par le navigateur sur les commandes et les bonus : bouton désactivé gris, bouton actif rouge.
- Contrôle du formulaire administrateur : bouton à contour, états actif et désactivé, variables de focus et actions secondaires.
- Focus clavier du bouton « Rechercher » : halo effectivement rouge `rgba(237, 28, 36, 0.5)`.
- Contrôle du tableau de bord, de la sélection des clients et du récapitulatif de livraison commerciale, sur ordinateur et mobile : aucune couleur bleue relevée sur les boutons et statuts contrôlés. Les accents informatifs sont gris `rgb(84, 84, 90)`.
- Tests Symfony des écrans et fenêtres AJAX : 36 tests, 445 assertions, sans échec.
- Validation Twig du récapitulatif de livraison commerciale et vérification des différences de fichiers.

La recherche porte sur les styles, contrôleurs d’interface et gabarits de l’application. Les bibliothèques tierces ne sont pas modifiées ; leurs variantes de boutons sont harmonisées par le thème commun. Les couleurs des séries statistiques, cartes géographiques, médias et documents externes ne sont pas recolorisées.
