# Adresse de livraison du revendeur

Dans « Modifier mon profil », la rubrique Adresse propose le lien discret « Ajouter une adresse de livraison ». Il ouvre un seul champ texte : rue, code postal, ville et pays sont saisis ensemble. Le revendeur peut modifier cette adresse ou effacer le champ pour la retirer. La société, le SIRET et l’adresse du compte restent verrouillés côté serveur ; le contact reste modifiable.

Le menu dédié et le bloc séparé du profil ont été retirés. Depuis le panier, le lien d’ajout ou de modification ouvre ce même profil en AJAX et conserve le brouillon et les quantités. À l’enregistrement, l’adresse est sélectionnée automatiquement. L’adresse du compte reste une autre destination possible lorsqu’elle est complète.

Les adresses déjà enregistrées avec plusieurs champs sont conservées et restent sélectionnables. Elles sont présentées sous forme d’un texte complet lors de leur modification. Les anciens endpoints du carnet restent compatibles, avec un formulaire d’un seul champ ; ils ne sont plus un menu principal de navigation.

Le choix est vérifié côté serveur avant le paiement. La destination est figée dans la tentative de paiement puis copiée dans la commande. Modifier ou retirer l’adresse du profil ne change jamais une commande ni un paiement commencé. Les reprises et remplacements Stripe conservent cette destination, y compris si MySQL réordonne les clés JSON.

La lecture et la modification des adresses sont filtrées par propriétaire, avec CSRF et validation de longueur. La suppression est un archivage. Les anciennes commandes sans destination connue gardent NULL. L’adresse de livraison ne modifie pas les coordonnées de facturation, les prix, le stock ou les quotas.

Les migrations additives `Version20261212090000` et `Version20261212120000` ajoutent le stockage et le texte libre. Les données existantes ne sont pas recalculées ; le retour arrière est bloqué si des destinations ou des textes libres seraient perdus. Les tests utilisent uniquement SQLite isolé et un double Stripe hors ligne.
