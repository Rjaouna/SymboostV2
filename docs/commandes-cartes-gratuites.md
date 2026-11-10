# Commandes de cartes à 0 €

Correction du 10 novembre 2026 : un prix catalogue de `0`, `0.00` ou `0,00`
est un tarif valide. Le type est sélectionnable et commandable par le revendeur
si son profil dispose d'un quota pour ce type et qu'il reste des chapelets disponibles.

Une commande peut avoir un total de 0 €. Elle consomme le quota normalement,
selon le nombre de chapelets commandés. Une confirmation répétée ne consomme
pas une seconde fois le quota.

Un tarif vide, invalide ou négatif reste bloqué. Les quotas absents, à zéro ou
épuisés et les types réservés aux cadeaux conservent leurs restrictions.

Les tests couvrent la disponibilité, l'enregistrement d'une commande gratuite,
le quota et les doublons, ainsi que la sélection, le récapitulatif à 0 € et
la confirmation dans le parcours revendeur.
