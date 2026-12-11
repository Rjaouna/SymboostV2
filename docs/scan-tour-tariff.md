# Indication du tarif au scan terrain

Un scan confirmé utilisant au moins un palier affiche une étiquette bleue « Tarif de tournée appliqué », les quantités et prix HT par SIM et le total HT du chapelet. Une courte apparition et un reflet lumineux attirent l'attention, sans confettis. Les préférences de réduction des animations sont respectées.

Un chapelet peut traverser plusieurs paliers et terminer au tarif catalogue : chaque portion est indiquée séparément. Un palier n'est pas présenté comme une réduction : son prix peut être égal ou supérieur au catalogue, ou zéro. Les cadeaux gardent leur priorité, leur icône et leurs confettis. Une vente hors tournée ou entièrement au catalogue n'affiche pas l'étiquette tarifaire.

Les prix et portions proviennent du même calcul serveur que les lignes de commande, sous le verrou transactionnel existant. Les nouvelles commandes conservent cet instantané dans `commande.field_tariff`. La liste des ventes propose « Tarif de tournée / Voir les prix » après rafraîchissement, sans rejouer l'animation. Une modification ultérieure des paliers ne réécrit pas le détail d'un ancien scan. Les ventes historiques sans instantané ne sont pas déduites des tarifs actuels.

La migration additive `Version20261211120000` ajoute uniquement cette colonne nullable. Elle n'altère aucun montant, quota, compteur, stock ou document existant. Son retour arrière est bloqué si un instantané existe.

Déploiement : appliquer les migrations puis recompiler les assets avec les commandes habituelles du projet. Les tests vérifient les frontières de paliers, le détail figé après modification des tarifs, l'exclusion des cadeaux et du catalogue, les réponses réseau perdues et l'absence de confettis pour un tarif.
