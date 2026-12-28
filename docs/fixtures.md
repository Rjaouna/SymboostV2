# Données de démonstration

Le groupe `symboost-demo` ajoute des données d’exemple dans une base de développement ou de test déjà migrée. Il ne supprime pas les données existantes. Utiliser une base dédiée reste recommandé, car ces données apparaissent dans les écrans et peuvent être manipulées comme des données ordinaires.

## Charger les exemples

Depuis PowerShell, avec la connexion de base de données de développement configurée et les migrations appliquées :

```powershell
$env:APP_ENV = 'dev'
$env:SYMBOOST_DEMO_PASSWORD = 'VotreMotDePasseDeTest123'
php bin/console doctrine:fixtures:load --group=symboost-demo --append
Remove-Item Env:SYMBOOST_DEMO_PASSWORD
```

Le mot de passe choisi est utilisé pour les nouveaux comptes de démonstration. Une seconde exécution ne change pas les mots de passe existants. Sans cette variable, le groupe ne charge aucune donnée. La variable doit contenir au moins huit caractères. **Conserver `--append`** : sans cette option, Doctrine propose de purger la base avant chargement.

## Contenu

- 4 profils de quota avec remises et limites par type ; un format de code et 5 types SIM, dont un réservé aux cadeaux.
- 3 commerciaux avec des accès différents, 6 revendeurs, leurs adresses, 3 zones et 3 tournées, dont une en attente de clôture.
- 15 chapelets de production et 75 cartes, ainsi qu’un chapelet de préproduction avec 5 cartes en attente.
- Commandes en attente, en cours, validées, livrées et annulées ; ventes locales et terrain, lignes de commande, compteurs, factures et lignes avec montants HT, TVA et TTC.
- Bonus et avoir d’échange, clients finaux, campagne cadeau en brouillon, limites tarifaires terrain, exemples de paiements en attente/expirés sans session bancaire, modèles d’e-mails et bannière de démonstration.
- Configuration de société de démonstration uniquement si aucune configuration n’existe.

Les comptes utilisent `commercial0@example.test` à `commercial2@example.test` et `revendeur00@example.test` à `revendeur21@example.test` (deux revendeurs par zone). Les références de stock et de documents sont fictives. Les modèles déjà personnalisés et la configuration de société existante sont conservés.

Les secrets, liens de réinitialisation, sessions bancaires réelles, envois d’e-mails et journaux techniques ne sont pas générés. Les fixtures ne contactent aucun prestataire de paiement ni service d’envoi.

## Autres groupes existants

Le groupe `bootstrap` initialise l’administrateur et la configuration de société. Il exige `ADMIN_FIXTURE_PASSWORD` et peut réinitialiser le mot de passe de l’administrateur correspondant. Le catalogue historique `QuotaFixtures` / `SimTypeFixtures` est distinct des exemples ci-dessus. Ne pas lancer tous les groupes avec `--append` sur une base existante sans vérifier les doublons.

## Test isolé

```powershell
php vendor/bin/phpunit tests/Service/SymBoostDemoFixturesTest.php
```

Le test utilise SQLite en mémoire et vérifie notamment deux chargements successifs. Il nécessite l’extension PHP `pdo_sqlite`.
