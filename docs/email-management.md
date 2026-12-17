# Gestion Email

## Déploiement

Branche de travail `feature/email-template-management`, référence initiale `cae7bc1083ca1870440e4d4b00ae5a6792c651c7`.
Sauvegarder la base avant toute migration, puis exécuter depuis la racine

```sh
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:email-templates:init
php bin/console asset-map:compile
php bin/console cache:clear --env=prod
```

La commande d’initialisation peut être répétée. Elle conserve les modèles existants.
La migration cible MySQL/MariaDB. Ne pas exécuter le retour de migration sans sauvegarde.

## Utilisation

Dans Configuration → Gestion Email, choisir un modèle. Modifier le contenu, le logo
HTTPS et le pied de page, puis vérifier l’aperçu ordinateur ou mobile.
Enregistrer le brouillon pour le conserver sans modifier les envois. Publier pour
activer la version. Le bouton de test utilise uniquement l’adresse saisie et des
données fictives. Restaurer l’original réactive le contenu historique du code.
La restauration d’une version enregistrée la place dans le brouillon.
L’onglet Historique présente les événements de transport, les erreurs et les secours.
« Accepté » signifie accepté par le transport, sans garantie de réception en boîte.

## Correspondance des envois

| Clé | Déclencheur et destinataire | Source historique |
|---|---|---|
| registration.verify | Inscription, adresse saisie | RegistrationController, registration/email_verification |
| account.approved | Validation revendeur, revendeur | UserController, registration/account_approved_credentials_email |
| account.welcome | Création administrateur, utilisateur | UserController, commercial/emails/welcome |
| account.reset | Demande de réinitialisation, utilisateur | ResetPasswordController, reset_password/email |
| quota.assigned | Premier quota, revendeur | UserQuotaListener, emails/quotas/quota_assigned |
| quota.changed | Changement de quota, revendeur | UserQuotaListener, emails/quotas/quota_changed |
| bonus.granted | Attribution de bonus, revendeur | BonusController, emails/bonus/index |
| usage.reset | Réinitialisation mensuelle, utilisateur | MonthlyUsageResetService, emails/usages/usage_reset |
| tour.closed | Clôture de tournée, gestion | TourneeController, HTML intégré |
| delivery.gifts | Dernier chapelet offert, gestion | VentesComptoirAdvindedApiController, texte intégré |
| monitoring.alert | Seuil de supervision, destinataire configuré | MonitoringAlertsCommand, texte intégré |
| mail.test | Test manuel administrateur | MailerController |

EmailVerifier utilise également registration.verify. Aucun envoi autonome de
confirmation de commande ou d’attribution de bonus modifié n’a été trouvé dans les
contrôleurs actuels. Les liens et secrets sont fournis par les services métier.
Les modèles personnalisés n’exécutent aucun Twig.
Le contenu initial proposé dans l’éditeur est une version simplifiée de chaque
message. Sans publication, l’envoi conserve le modèle historique du code.

## Architecture et fichiers

- `src/Email/` contient le catalogue, la validation HTML, le service d’envoi et
  le suivi des événements Symfony Mailer.
- `src/Entity/EmailTemplate.php` et `EmailDeliveryLog.php` stockent les modèles,
  versions et événements. La migration est
  `migrations/Version20261217010000.php`.
- `src/Command/InitializeEmailTemplatesCommand.php` initialise le catalogue.
- `src/Controller/EmailTemplateController.php`,
  `templates/admin/email/index.html.twig` et `assets/email-manager.js` fournissent
  l’administration. Le menu est dans `templates/_nav/_admin_portal.html.twig`.
- Les contrôleurs et services de la table de correspondance utilisent désormais
  `ManagedMailer`. La configuration est dans `config/services.yaml`.
- Les tests sont dans `tests/Email/`, `tests/Service/`, `tests/Controller/`,
  `tests/Logging/` et `tests/Support/`.

## Vérifications réalisées

Les tests ciblés couvrent la validation et l’échappement, les liens obligatoires,
le secours avec pièce jointe, les brouillons, la publication, l’initialisation
idempotente, le contrôle d’accès et CSRF. Les tests de services quota, usages,
clôture et journalisation passent également. Les validations Twig, conteneur,
mapping Doctrine et syntaxe JavaScript ont été exécutées.

La suite complète n’a pas abouti sur cet environnement. Des tests existants
attendent des tables absentes de la base SQLite vierge et le processus a atteint
sa limite mémoire. La migration MySQL, le rendu dans les clients de messagerie
et le transport SMTP réel restent à vérifier en préproduction. PHP signale aussi
un chargement bloqué de l’extension MongoDB locale.

Pour obtenir la liste exacte des fichiers et commits depuis la référence
initiale, utiliser `git diff --name-only cae7bc1..HEAD` et
`git log --oneline cae7bc1..HEAD`.

## Retour arrière

Pour désactiver une personnalisation, restaurer l’original dans l’interface.
Pour revenir au code antérieur, conserver d’abord une sauvegarde et exporter
`email_template` et `email_delivery_log`. Arrêter les workers avant changement.
Sur une copie de préproduction, vérifier les migrations appliquées avec
`php bin/console doctrine:migrations:status`. Si cette migration est la dernière
appliquée, exécuter `php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261217010000' --down`.
Cette opération supprime les deux tables et leurs données. Restaurer la sauvegarde
si ces données doivent être récupérées. Revenir au commit de référence dans un
déploiement séparé, compiler les assets, vider le cache et redémarrer les workers.
Ne pas réinitialiser une branche partagée ni annuler des migrations ultérieures.

## Liste des fichiers modifiés

- `assets/email-manager.js`
- `config/services.yaml`
- `docs/email-management.md`
- `migrations/Version20261217010000.php`
- `src/Command/InitializeEmailTemplatesCommand.php`
- `src/Command/MonitoringAlertsCommand.php`
- `src/Controller/BonusController.php`
- `src/Controller/EmailTemplateController.php`
- `src/Controller/MailerController.php`
- `src/Controller/Management/VentesComptoirAdvindedApiController.php`
- `src/Controller/RegistrationController.php`
- `src/Controller/ResetPasswordController.php`
- `src/Controller/TourneeController.php`
- `src/Controller/UserController.php`
- `src/Email/EmailCatalog.php`
- `src/Email/EmailContent.php`
- `src/Email/EmailDeliverySubscriber.php`
- `src/Email/ManagedMailer.php`
- `src/Entity/EmailDeliveryLog.php`
- `src/Entity/EmailTemplate.php`
- `src/EventListener/UserQuotaListener.php`
- `src/Security/EmailVerifier.php`
- `src/Service/EmailService.php`
- `src/Service/MonthlyUsageResetService.php`
- `templates/_nav/_admin_portal.html.twig`
- `templates/admin/email/index.html.twig`
- `tests/Controller/TourneeClosureTest.php`
- `tests/Email/EmailAdminTest.php`
- `tests/Email/EmailManagementTest.php`
- `tests/Logging/EmailFailureLoggerTest.php`
- `tests/Service/EmailServiceTest.php`
- `tests/Service/MonthlyUsageResetServiceTest.php`
- `tests/Support/TestEmailFailureLogger.php`
- `tests/Support/TestManagedMailer.php`
