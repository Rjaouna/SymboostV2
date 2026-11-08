# Quotas par type de carte et réductions

Les plafonds sont définis dans chaque fiche de type, pour chaque profil de quota. Ils sont exprimés en chapelets de cinq SIM. Une valeur de zéro interdit ce type pour ce profil. Une nouvelle carte ou un nouveau profil n’accorde aucun droit de commande par défaut. Le catalogue affiche aussi les types non autorisés, avec une explication.

Les types réservés aux cadeaux sont exclus des commandes revendeur et du détail des quotas. Dans leur formulaire d’administration, cocher « Réservé aux cadeaux » masque et désactive les quotas de commande ; les valeurs existantes sont conservées et ne sont pas modifiées lors de l’enregistrement. Décocher l’option réaffiche les champs.

Le code des nouveaux types est généré automatiquement, unique et immuable. Les codes existants sont conservés. Aucun calcul de quota ne dépend du code ou du nom. Le rapprochement avec les quatre catégories historiques intervient uniquement pendant la migration ; l’ancien repérage des visuels est conservé pour l’illustration par défaut.

## Déploiement

Sauvegarder la base entière et prévoir une bascule en maintenance : déployer ensemble les sources et les deux migrations `20261104170000` et `20261104170100`, puis vider le cache et compiler les assets selon la procédure habituelle du projet.

```sh
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console cache:clear --env=prod
php bin/console asset-map:compile --env=prod
```

La première migration ajoute les relations et les champs de tarification. Elle s’arrête avant tout changement si des codes SIM sont dupliqués. La seconde reprend les plafonds et consommations existants. Les anciennes colonnes sont conservées comme données de reprise et ne gouvernent plus les commandes. Les tarifs des commandes existantes ne sont pas recalculés.

Plusieurs types pouvaient partager un compteur historique : la consommation est copiée prudemment sur chacun des types reconnus. Les bonus et avoirs en attente sont repris une seule fois, sur le type canonique, à leur montant historique figé au moment de la migration. Un bonus historique sans type canonique ou tarif exploitable bloque la reprise pour permettre une correction explicite. Les types non reconnus, dont SIM 25, restent visibles mais doivent être configurés dans l’administration.

Les réductions existantes sont initialisées à **0 %**. Configurer explicitement chaque remise souhaitée, par exemple 20 % pour Starter. Il n’existe aucune remise déduite du nom du profil.

Les migrations ne proposent pas de retour destructeur vers quatre compteurs : utiliser la sauvegarde de bascule si un retour arrière est nécessaire. Ne pas relancer les fixtures sur une base existante.

## Tarification et historique

Le prix du catalogue reste exprimé TTC par SIM. La réduction du profil est appliquée côté serveur ; le prix net est arrondi au centime par SIM avant multiplication. Exemple : 3,00 € avec 20 % donne 2,40 € par SIM et 12,00 € par chapelet. Le navigateur ne décide ni du prix, ni du droit de commande.

Le prix initial, le prix net, le pourcentage et le nom du type sont enregistrés sur les nouvelles lignes de commande. Modifier ensuite le catalogue ou le profil ne change pas ces montants ni leur facturation. Le récapitulatif confirmé est conservé en session : si son tarif change entre l’affichage et la confirmation, la commande est refusée avant enregistrement et doit être vérifiée de nouveau.

La réduction s’applique aussi aux échanges de bonus. Le montant réellement dépensé est conservé pour générer l’avoir correspondant une seule fois, via le service de facturation existant. Un échange à coût nul n’est pas proposé ; il ne doit pas créer des droits supplémentaires gratuits. Un tarif de bonus devenu différent du montant présenté est refusé avant débit.

Les cadeaux restent hors quota et continuent d’utiliser leur circuit existant. Les consommations sont par couple revendeur/type. Les bonus conservent leur fonctionnement existant de reconstitution de capacité de commande ; un solde de capacité supplémentaire est affiché dans le détail du quota. La remise ne dépend pas de cette consommation.

La consommation est enregistrée à la création de la commande, comme dans le flux existant.

## Cohérence et vérification

Les commandes et échanges verrouillent le compte du revendeur, puis relisent ses consommations, son profil, les types et leurs plafonds. Un doublon de confirmation de commande conserve la protection existante par identifiant de brouillon. Les écritures de commande, quota et bonus sont transactionnelles. Les remises sont relues sous verrou ; elles ne sont pas reprises depuis les données du formulaire.

Le reset mensuel agit aussi sur les consommations par type. Les montants de bonus en attente restent conservés jusqu’à la génération de l’avoir. La modale de quota utilise le vrai catalogue et ses visuels ; elle se met à jour silencieusement, y compris lorsqu’un type vient d’être créé.

Les tests couvrent notamment : reprise des anciens plafonds et compteurs, absence de collision SIM 25/SIM 5, panier multi-types, droits indépendants, types visibles mais non autorisés, formulaires sans champ code, remises de profil, prix confirmés, reprise de consommation sous verrou, bonus remisés, historique de prix et avoirs sans double génération.
