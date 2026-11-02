# Visuels SIM et espaces professionnels

Les types de SIM acceptent un visuel PNG, JPG ou WebP, limité à 5 Mo et 6 000 pixels par côté. L’administration permet de prévisualiser l’image, la remplacer ou revenir au visuel SYM Boost. Les formulaires Symfony existants, la protection CSRF et l’enregistrement AJAX prennent en charge les fichiers.

Le nom original du fichier n’est pas utilisé pour le stockage. Chaque import reçoit un nom aléatoire dans `public/uploads/sim-types/`. Un remplacement supprime l’ancien fichier après la réussite de l’enregistrement. Une erreur de base de données supprime le nouveau fichier. Ce dossier contient des médias à conserver avec les données de l’application.

Appliquer la migration `Version20261029130000` avant d’utiliser le champ `SimType.imageFilename`. Les commandes et les tarifs ne changent pas.

Les pochettes SVG du catalogue se trouvent dans `assets/img/sim-types/`. Les types existants 5, 10, 15, 20 et offerts bénéficient automatiquement de leur illustration. Les autres types disposent d’une pochette générique. Ces dessins n’ajoutent aucune offre, aucun volume de données ni tarif au catalogue.

Les trois espaces utilisent la barre de navigation rouge de `portal.css` et un en-tête commun. Les revendeurs et commerciaux conservent leurs liens dans `_nav/_portal.html.twig`. L’administration utilise `_nav/_admin_portal.html.twig`, avec cinq rubriques : Opérations, Stock SIM, Réseau, Territoires et Configuration. Un clic sur une rubrique ouvre ses liens, la page active est repérée et la touche Échap ferme le volet. Sous 992 pixels, les rubriques deviennent des sections dépliables dans un panneau clair. Les liens visibles dépendent du rôle de l’utilisateur. La remise à zéro des usages conserve sa confirmation par mot de passe et sa protection CSRF.
