# Centre de supervision

## Architecture

- `AppEventLogger` normalise les événements, masque les données sensibles, pseudonymise l’identifiant de session avec HMAC et écrit dans `monitoring_event`.
- En cas d’indisponibilité du stockage central, les erreurs et les événements d’audit basculent vers Monolog; le contexte de secours conserve uniquement les champs d’audit autorisés et filtrés.
- Les subscribers Symfony couvrent les exceptions HTTP, les réponses 500, les accès refusés, les requêtes lentes, les connexions et les commandes `app:*`.
- Le subscriber Doctrine audite les créations, modifications et suppressions des entités métier autorisées. Les anciennes et nouvelles valeurs sont conservées seulement pour une liste de champs explicitement autorisés.
- Les échecs d’envoi d’e-mails sont ajoutés au journal avec le contexte opérationnel; le destinataire et le contenu du message restent hors de la base de supervision.
- Le collecteur JavaScript observe les erreurs non interceptées, promesses rejetées, ressources, Fetch/AJAX, XMLHttpRequest, Turbo, erreurs HTTP et états réseau. Les événements front sont limités, enregistrés dans IndexedDB et supprimés de la file uniquement après accusé de réception.
- Le centre réservé à `ROLE_ADMIN` utilise des requêtes paginées, un rafraîchissement AJAX, des filtres, un panneau de détail, les incidents regroupés et un export CSV limité à 5 000 lignes. Sa page Configuration permet de régler les seuils d’alerte, la temporisation et les durées de conservation; chaque changement est ajouté au journal d’audit.

Le tableau ne fabrique pas de chiffres. Avant la migration, il signale que le stockage doit être initialisé; une fois activé, un journal vide affiche des valeurs réelles égales à zéro.

## Déploiement

Après le déploiement du code :

```bash
APP_ENV=prod APP_DEBUG=0 php bin/console doctrine:migrations:migrate --no-interaction
APP_ENV=prod APP_DEBUG=0 php bin/console asset-map:compile
APP_ENV=prod APP_DEBUG=0 php bin/console cache:clear
```

Les migrations `Version20261213140000` et `Version20261213150000` créent respectivement les événements/notes et les réglages de supervision. Le retour arrière des journaux est bloqué tant qu’ils contiennent des lignes; celui des réglages est bloqué une fois qu’ils ont été personnalisés.

## Alertes et purge planifiées

L’application n’impose aucun worker permanent. Sur l’hébergement, ajouter deux tâches cron/cPanel :

```bash
*/5 * * * * cd /chemin/vers/SymboostV2 && APP_ENV=prod APP_DEBUG=0 php bin/console app:monitoring:alert-check
15 2 * * * cd /chemin/vers/SymboostV2 && APP_ENV=prod APP_DEBUG=0 php bin/console app:monitoring:purge
```

Définir `MONITORING_ALERT_RECIPIENT` dans l’environnement de production pour recevoir les alertes et vérifier que `MAILER_DSN` permet l’envoi. Les seuils et temporisations se règlent depuis **Supervision → Configuration**. La commande accepte aussi des options pour une exécution ponctuelle :

```bash
php bin/console app:monitoring:alert-check --window-minutes=5 --critical=1 --http-5xx=5 --login-failures=10 --database-errors=1 --slow-requests=10 --cooldown-minutes=15
```

Les répétitions du même type d’alerte sont regroupées pendant la durée de temporisation. La purge planifiée utilise les durées définies dans la page Configuration. La commande accepte `--activity-days` et `--audit-days` pour une purge ponctuelle; l’audit doit rester au moins aussi longtemps que l’activité.

## Confidentialité et limites connues

- Les valeurs de formulaires, corps HTTP, mots de passe, cookies, jetons, clés, e-mails, numéros de téléphone et données de carte ne sont pas collectés par le journal applicatif.
- Les URL sont nettoyées de leur query string et fragment. L’identifiant de session stocké est un HMAC, pas le cookie ni l’identifiant brut.
- L’endpoint de collecte front exige une origine de même site, du JSON, une taille maximale de 64 Ko, 20 événements par lot et un débit maximal de 120 événements par session/adresse pseudonymisée par minute.
- L’alerte planifiée dépend du cron et du mailer configurés. Si la base de données est hors service, les erreurs backend sont conservées dans les fichiers Monolog; elles ne peuvent pas apparaître dans le tableau tant que la base n’est pas revenue.
- Une durée de coupure front est calculée à partir des événements `offline`/`online` du navigateur et n’est confirmée qu’après une sonde serveur réussie. Un échec d’une requête alors que le navigateur se croit connecté reste un échec réseau/API, pas une coupure Internet présumée.
- La rotation Monolog de production conserve au plus 14 fichiers quotidiens par canal. La purge du journal de supervision est distincte et doit être programmée avec cron.
- L’audit automatique couvre les changements Doctrine des entités listées dans `DoctrineAuditSubscriber`, ainsi que les exports du journal et le suivi des incidents. Les refus métier ne sont pas encore uniformément instrumentés dans tous les parcours.

## Vérifications réalisées

- `php -l` sur les classes, migrations et tests de supervision : réussi.
- `vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Monitoring` : 8 tests et 25 assertions réussis, avec SQLite en mémoire.
- `node --check` sur les modules JavaScript de supervision : réussi.
- `node --test tests/Ui/async_transport.test.mjs tests/Ui/feedback.test.mjs` : 21 tests réussis.
- Analyse syntaxique Twig des quatre vues de supervision et YAML des configurations Monolog/services : réussie.
- La suite complète `tests/Ui` n’est pas verte dans le dépôt courant : 84 tests réussis et 55 échoués, notamment plusieurs tests qui suppriment les imports des contrôleurs dans leur harness et des attentes Stripe qui ne correspondent pas au contrôleur actuel. Ces échecs ne sont pas inclus dans les tests ciblés de supervision.
- Le démarrage de Symfony et les contrôles d’intégration de migrations/routes n’ont pas pu être effectués localement : PHP Dotenv n’a pas accès au fichier `.env` de ce poste. Il faut exécuter les migrations et une vérification HTTP après configuration de l’environnement local ou sur l’hébergement.
