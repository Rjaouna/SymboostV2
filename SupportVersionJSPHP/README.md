# SupportApp PHP / JavaScript / HTML5

Copie autonome de SupportApp : interface, CSS, polices, icones et JavaScript conserves sans modification. Le serveur est reimplemente en PHP. Aucun serveur Node.js, npm ou Composer n'est necessaire en exploitation.

## Donnees sensibles

La base SQLite et les images privees sont deja copiees dans `private/`. Les comptes, mots de passe haches, clients, contrats, taches et historiques sont conserves. Les anciennes sessions ne sont pas importees : reconnectez-vous avec les identifiants habituels.

Les deux applications ont des bases independantes. Une modification dans l'une ne se synchronise PAS vers l'autre. Ne faites pas travailler des utilisateurs sur les deux versions en parallele. Avant une bascule definitive, figer les saisies, sauvegarder et recopier la derniere base avec un export SQLite coherent.

Ce dossier et toute archive le contenant sont confidentiels. Ne jamais les publier dans Git ni laisser une archive accessible depuis le site. Les donnees privees sont exclues de Git : un clone Git seul ne suffit pas pour deployer les donnees.

## Serveur requis

- PHP 8.4 ou plus recent, extensions PDO_SQLite, fileinfo, mbstring, intl et session.
- Apache avec mod_rewrite et AllowOverride pour `public/.htaccess`, ou un serveur equivalent configure manuellement.
- HTTPS obligatoire en production.
- Droit d'ecriture pour PHP sur `private/database/`, `private/uploads/`, `private/sessions/` et `private/logs/`. Ne pas appliquer chmod 777.
- Uploads PHP : `upload_max_filesize=5M`, `post_max_size=6M`, `max_file_uploads=1`.

PHP 8.4 permet de conserver les formulaires PATCH et les logos sans changer le JavaScript, via [request_parse_body](https://www.php.net/manual/en/function.request-parse-body.php).

## Hebergement sur support.preprod.center

1. Importer le dossier complet, de preference en dehors d'un repertoire public existant.
2. Dans le panneau d'hebergement, pointer la racine du sous-domaine vers `SupportVersionJSPHP/public`, PAS vers `SupportVersionJSPHP`.
3. Activer PHP 8.4, les extensions et le certificat HTTPS.
4. Pour un proxy HTTPS, definir explicitement `SUPPORT_SECURE_COOKIES=1` dans l'environnement PHP, ou creer un fichier prive `config.local.php` qui retourne `['secure_cookies' => true]`. Les en-tetes proxy non fiables ne sont pas utilises.
5. Executer `php tools/check.php` si un terminal est disponible.
6. Tester connexion administrateur et client, logos, filtres, saisie de temps et devis. Verifier que `/private/database/supportapp.sqlite`, `/config.php` et `/.gitignore` sont inaccessibles par HTTP.

Ne pas ecraser une base deja utilisee lors d'une mise a jour. Sauvegarder ensemble la base avec l'API SQLite de sauvegarde et les images privees. Ne pas copier seulement le fichier SQLite pendant que le journal WAL est actif.

## Lancement local

```powershell
php -d upload_max_filesize=5M -d post_max_size=6M -S 127.0.0.1:3012 -t public router.php
```

Ouvrir http://localhost:3012/. Le serveur integre PHP est reserve au developpement, pas a la production.

## Securite et comportement

Requetes SQL preparees, autorisations administrateur/client, isolation des donnees client, sessions privees HttpOnly/SameSite, rotation a la connexion, expiration 12 h, jetons CSRF, limitation des connexions persistante par IP, validation reelle des images JPG/PNG/WebP (5 Mo), transactions et verrous SQLite pour les modifications sensibles. Les prolongations utilisent une revision de contrat et un verrou d'ecriture. Les erreurs internes ne sont pas renvoyees au navigateur.

La limitation IP utilise l'adresse du serveur distant, jamais un en-tete arbitraire. Derriere un reverse proxy, configurer l'adresse reelle uniquement dans le serveur web avec la liste des proxies de confiance. Il n'y a pas de garantie de securite absolue : maintenir PHP et le serveur a jour, changer les mots de passe faibles existants, restreindre les sauvegardes et tester l'environnement d'hebergement restent necessaires.

## Verification locale

`migration-manifest.json` contient les empreintes des fichiers visuels et des tables metier au moment de la copie, sans leurs contenus. `tools/import-from-node.mjs` est uniquement un outil de migration locale et refuse d'ecraser une base existante. Les tests sont dans `tests/`; ils utilisent des bases temporaires et ne modifient pas les donnees livrees.

Le resultat des controles locaux et les commandes de regression figurent dans `VERIFICATION.md`.
