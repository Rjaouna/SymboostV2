# Réinitialisation et changement de mot de passe

## Incident corrigé

Le POST `/client/profile/password` pouvait renvoyer HTTP 500 lorsque l’hébergement ne pouvait pas joindre `api.pwnedpasswords.com`. L’exception du contrôle des mots de passe compromis remontait jusqu’au contrôleur, avant tout enregistrement. Le même contrôle est utilisé pour la réinitialisation administrateur et par lien reçu par e-mail.

Le client `password_check.client` utilise une connexion locale IPv4, un délai d’inactivité de 4 secondes, une durée maximale de 8 secondes et une nouvelle tentative au maximum. Seul le contrôle de mot de passe utilise ces réglages ; le client HTTP des autres services n’est pas modifié. La configuration d’activation du validateur Symfony et son endpoint sont hérités.

La contrainte de l’application délègue toujours la recherche à Symfony. Si le service signale un mot de passe compromis, il reste refusé. Une erreur réseau ou HTTP devient une erreur de validation visible avec HTTP 422 et le mot de passe enregistré reste inchangé. Les protections CSRF, la confirmation et le contrôle de l’ancien mot de passe sont conservés. Les règles de robustesse dépendent du compte concerné, comme décrit ci-dessous.

La nouvelle entrée d’erreur applicative contient le type d’échec et le statut HTTP éventuel, sans mot de passe, préfixe de hash, corps de réponse ni trace de l’exception externe. Son niveau `error` permet sa conservation par le journal de production. Les erreurs globales des formulaires sont également affichées dans les deux espaces.

## Règles simplifiées pour les revendeurs

À la demande du métier, les revendeurs peuvent choisir un mot de passe d’au moins 6 caractères sans obligation de symbole, de majuscule ou de minuscule. Le score de robustesse Symfony n’est plus imposé à ces comptes. Cette règle s’applique à l’activation ou à la réinitialisation par lien reçu par e-mail, au changement depuis le profil et à la réinitialisation par un administrateur. Les comptes privilégiés et les commerciaux conservent leur minimum de 12 caractères.

Le contrôle des mots de passe compromis, la longueur maximale, la confirmation, le hash et les protections des formulaires restent actifs. Les comptes administrateurs, y compris ceux dont le type serait « Revendeur », ainsi que les commerciaux conservent le contrôle de robustesse. Les mots de passe déjà enregistrés ne sont pas modifiés et le générateur aléatoire reste disponible.

## Mise en production

Déployer les fichiers PHP, YAML et Twig du correctif selon le processus habituel, puis reconstruire le conteneur de production :

```sh
cd /home/www/sym-boost.com/SymboostV2
php bin/console cache:clear --env=prod --no-debug
```

Aucune migration de base de données ni nouvelle dépendance Composer n’est nécessaire.

Pour contrôler la connexion depuis l’hébergement sans utiliser de mot de passe réel :

```sh
curl -4 --connect-timeout 4 --max-time 8 --silent --show-error --output /dev/null --write-out 'HTTP %{http_code}\n' https://api.pwnedpasswords.com/range/00000
```

La réponse attendue est HTTP 200. Si la connexion IPv4 reste impossible, l’hébergeur doit rétablir l’accès HTTPS sortant à ce service. Le correctif ne contourne pas ce contrôle de sécurité : l’utilisateur reçoit alors une erreur explicite et peut réessayer lorsque l’accès est rétabli.

## Vérifications

Sur la fiche administrateur d’un revendeur ou commercial, la réinitialisation actualise uniquement son bloc et affiche le résultat près des champs. Le défilement et les modifications non enregistrées des autres formulaires sont conservés, y compris en cas de validation refusée. Sans JavaScript, la redirection revient à l’ancre du bloc et conserve le message local.

Le bouton Générer utilise Web Crypto pour produire 24 caractères avec majuscules, minuscules, chiffres et symboles. Il renseigne les deux champs sans valider le formulaire. La copie nécessite un clic explicite ; une copie refusée par le navigateur affiche un message. Les mots de passe générés ne sont pas placés dans le stockage du navigateur, les URL ou les journaux. Le serveur conserve ses validations habituelles avant tout changement.

Les tests couvrent un contrôle distant réussi, un mot de passe compromis, une erreur de transport et une réponse HTTP 503. Ils vérifient aussi la confidentialité du journal, le maintien du hash lors d’un refus, le changement valide depuis le profil avec conservation de la session, et les validations de la réinitialisation administrateur.
