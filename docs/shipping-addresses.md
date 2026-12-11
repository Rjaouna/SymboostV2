# Adresses de livraison des revendeurs

## Règles

- Dans son profil, le revendeur peut modifier le nom du contact et son téléphone. L’email, la société, le SIRET et l’adresse du compte sont désactivés dans le formulaire Symfony : un POST manuel ne permet pas de les modifier. L’administration conserve son formulaire de gestion des utilisateurs.
- « Mes adresses de livraison » est accessible depuis le profil et le menu du compte. Chaque revendeur peut ajouter, modifier ou retirer ses propres adresses et choisir une adresse par défaut. Une adresse contient un nom, un destinataire, la rue, un complément facultatif, un code postal, une ville, un pays et un téléphone facultatif.
- Le panier propose l’adresse du compte lorsqu’elle contient une adresse, une ville et un pays, ainsi que les adresses actives du carnet. Le code postal des anciens comptes peut être inclus dans leur adresse libre ; aucune donnée historique n’est devinée ou réécrite.
- La sélection privilégie une adresse du carnet marquée par défaut, puis l’adresse du compte, puis la première adresse disponible. Sans destination valide, la commande doit repasser par le choix d’adresse.
- L’ajout d’adresse pendant la commande conserve le brouillon et les quantités, puis sélectionne l’adresse enregistrée. Le lien de retour accepte uniquement la route interne du panier.
- Le récapitulatif présente la destination à confirmer. Si elle est modifiée ou retirée avant le démarrage du paiement, le serveur exige une nouvelle vérification. Ni quota ni paiement ne sont créés dans ce cas.
- La tentative de paiement enregistre une copie complète de l’adresse. Cette copie est transmise à la commande à sa confirmation. Un changement du carnet ou de son adresse par défaut n’altère jamais un paiement commencé ou une commande existante. Les reprises et remplacements de sessions Stripe conservent aussi cette copie.
- L’adresse apparaît pendant le paiement, dans le détail de la commande revendeur et admin, et sur la liste admin des commandes à livrer. Elle ne modifie pas l’adresse de facturation, les prix, les quotas, le stock ou la géolocalisation des tournées.

## Protection et conservation

Les routes exigent un revendeur connecté. Les lectures, modifications et suppressions sont filtrées par propriétaire ; les formulaires utilisent CSRF et la validation Symfony. La suppression archive l’adresse. Le choix au démarrage du paiement est vérifié sous le verrou du compte, partagé avec la gestion du carnet. Ce même verrou empêche deux sauvegardes concurrentes de créer deux adresses par défaut.

La suppression administrative d’un compte peut supprimer son carnet dépendant. Les copies de destination des commandes et paiements restent indépendantes du carnet. Les anciennes commandes et tentatives conservent une destination inconnue (`NULL`) plutôt qu’une adresse reconstituée après coup.

## Déploiement

La migration additive `DoctrineMigrations\Version20261212090000` ajoute `shipping_address` et les colonnes JSON nullable `shipping_address_snapshot` de `commande` et `order_checkout`. Aucun recalcul de données existantes. Un retour arrière est refusé si des adresses ou destinations ont été enregistrées.

Déployer le code, installer les dépendances du lock habituel, appliquer les migrations en production puis recompiler les assets. Les contrôles automatisés utilisent exclusivement une base SQLite isolée et un double Stripe hors ligne ; aucun paiement réel n’est nécessaire.
