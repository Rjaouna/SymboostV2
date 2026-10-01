# Audit UX/UI et routes - SYM Boost

Date de contrôle : 30 septembre 2026.

## 1. Périmètre

Le contrôle porte sur le shell Symfony, les trois profils de test (administrateur,
commercial et revendeur), les pages d'authentification, les formulaires, les
tableaux, les dashboards, la navigation et les routes exposées par l'application.

La méthode combine :

- inventaire Symfony des routes ;
- parcours HTTP authentifié des liens sans effet de bord ;
- capture et inspection visuelle en 1440 x 1000 et 390 x 844 ;
- collecte des erreurs JavaScript ;
- vérification de Twig, du conteneur, des migrations et des tests fonctionnels.

Les routes de suppression, migration, réinitialisation, géocodage, génération de
facture et autres actions modifiant les données ne sont pas exécutées par le
crawler. Elles sont contrôlées par la compilation du routeur et les tests ciblés.

## 2. Résultat de contrôle

| Contrôle | Résultat |
| --- | --- |
| Routes d'application chargées par Symfony | 129 |
| Pages sûres parcourues comme administrateur | 44, toutes en HTTP 200 |
| Pages sûres parcourues comme commercial | 2, toutes en HTTP 200 |
| Pages sûres parcourues comme revendeur | 10, toutes en HTTP 200 |
| Erreurs JavaScript sur le parcours final | 0 |
| Débordements horizontaux sur les vues contrôlées | 0 |
| Identité du logo fourni | Identique au logo du projet |

## 3. Identité visuelle appliquée

- rouge officiel #ed1c24 pour les actions principales, liens, focus et repères ;
- noir #151517 pour la navigation et les surfaces structurantes ;
- gris neutres pour le canvas, les bordures, le texte et les états secondaires ;
- vert et orange conservés uniquement pour les statuts métier ;
- graphiques, emails, manifest PWA et barre de progression Turbo alignés ;
- Bootstrap Icons et OpenLayers servis localement pour les écrans critiques ;
- boutons destructifs réservés au rouge sombre sémantique ;
- formulaires harmonisés avec une hauteur minimale de 44 px, des labels
  persistants, un focus rouge visible et les mêmes états désactivé/erreur.

## 4. Anomalies détectées et corrigées

### Connexion

Un script global interceptait tous les boutons de soumission. Son sélecteur a été
limité aux liens factices et la connexion fonctionne de nouveau.

### Redirection selon le rôle

En l'absence de configuration société, tous les profils étaient envoyés vers une
page réservée à l'administrateur, ce qui produisait un HTTP 403. Seul
l'administrateur est désormais redirigé vers la configuration ; le commercial et
le revendeur accèdent à leur dashboard.

### Tournées commerciales

La route des tournées utilisait une variable non définie et produisait un HTTP 500.
Le commercial connecté est maintenant recherché par son identifiant et l'écran
gère correctement l'absence de fiche commerciale associée.

### JavaScript des tableaux

Le script DataTables supposait que jQuery était toujours présent et levait
« $ is not defined ». L'initialisation vérifie maintenant la dépendance avant de
s'exécuter.

## 5. Responsive et accessibilité

Les vues de connexion, configuration, édition utilisateur et dashboard revendeur
ont été contrôlées sur desktop et mobile. Les champs, boutons et textes restent
dans leur conteneur, les actions passent en pleine largeur lorsque nécessaire et
la navigation devient un panneau mobile. Le focus clavier est visible et le
contraste du texte courant vise au moins 4,5:1.

## 6. Risques résiduels

- certaines routes historiques acceptent encore plusieurs méthodes HTTP ;
- plusieurs opérations avec effet de bord restent accessibles en GET et devraient
  être converties en POST avec jeton CSRF ;
- des pages historiques contiennent encore des styles locaux ;
- certaines fonctions dépendent de CDN ou de services externes ;
- la route historique contenant /commeciaux conserve sa faute pour ne pas casser
  les liens existants ;
- des dépréciations PHP/Symfony restent visibles dans les logs sans bloquer le
  fonctionnement.

## 7. Recommandations suivantes

1. Convertir les actions sensibles GET en POST et ajouter les contrôles CSRF.
2. Ajouter des tests fonctionnels pour les routes métier avec effet de bord.
3. Migrer progressivement les derniers styles inline vers le design system.
4. Remplacer ou versionner localement les dépendances critiques chargées par CDN.
