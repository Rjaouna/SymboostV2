# Remise à zéro des données opérationnelles

L’accès est visible dans **Configuration → Réinitialiser les données**, ainsi que sur la page principale des paramètres et sur la fiche de modification de la configuration. L’ancien bloc d’import des cinq types de cartes n’est plus affiché ; les types se gèrent dans **Stock SIM → Types de cartes**.

L’ouverture de la fenêtre affiche le périmètre de la suppression sans l’exécuter. L’administrateur doit saisir **VIDER** et valider explicitement. La route POST conserve sa vérification du rôle administrateur, du jeton CSRF et de l’activation serveur ; le mot de confirmation est aussi vérifié côté serveur avant toute transaction.

En développement et en test, l’action est disponible. En production, le paramètre serveur `DATABASE_RESET_ENABLED=1` doit être défini selon le mécanisme de configuration de l’hébergement, puis le cache de production reconstruit. Sans cette activation, l’accès reste visible et la suppression est verrouillée avec une explication.

La route supprime les historiques de cadeaux attribués liés aux commandes et documents, lignes de facture, factures et avoirs, lignes de commande (y compris commandes groupées), commandes, cartes SIM, cartes en attente et chapelets, dans une transaction unique. Les liens des avoirs aux factures sont détachés avant suppression. Les clés étrangères restent actives : les données enfants sont traitées avant leurs parents.

Les comptes utilisateurs, types de cartes, profils de quota, réglages et séquences de numérotation sont conservés. Les consommations et soldes bonus des utilisateurs ne sont pas modifiés. Les définitions des campagnes et les apparitions passées sont conservées ; les campagnes actives sont mises en pause, les compteurs de gains remis à zéro et les versions de programmation invalidées pour empêcher une nouvelle réclamation d’un ancien créneau. Une campagne terminée ou épuisée n’est pas réactivée automatiquement.

Si une étape échoue, toutes les suppressions et modifications précédentes sont annulées et le message indique l’étape concernée. Les tests fonctionnels reproduisent les cadeaux avec facture et avoir, une commande groupée et le stock, avec les clés étrangères actives, puis simulent une erreur en fin de nettoyage pour vérifier le rollback complet.

Cette opération étant irréversible, conserver une sauvegarde de la base et l’exécuter pendant une période de maintenance sans commandes ou réclamations simultanées.
