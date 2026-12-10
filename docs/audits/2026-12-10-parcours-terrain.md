# Audit du parcours de vente terrain — 10 décembre 2026

## Correction de la clôture de visite

Le parcours de facturation immédiate ne terminait pas la visite. La facture et
les commandes étaient enregistrées, mais le client restait affecté à la tournée.
Le correctif enregistre désormais ensemble : facture, reçu de validation,
livraison des cartes facturées, date de visite, client livré, retrait du client
et état terminé de la dernière tournée. Un règlement à encaisser ne bloque pas
la fin de visite ; son statut de paiement reste « Non payé ».

Une vente ajoutée après le récapitulatif reste en attente de facturation et garde
la visite ouverte. Le reçu mémorise le résultat de sa propre visite : une reprise
ancienne ne termine jamais une nouvelle affectation du client.

La finalisation prend un mutex par tournée avant le verrou du client. Ce mutex
ne verrouille pas la ligne tournée utilisée par les scans. Cela permet de
sérialiser les derniers clients sans inverser l’ordre de verrouillage du stock.
La clôture manuelle réutilise le même service et refuse de cacher des ventes non
facturées. Elle reste possible pour les visites facturées avant ce correctif.

## Audit du parcours complet

Périmètre : sélection d’un client affecté, accès direct/QR, scans de stock,
cadeaux, récapitulatif, consentement, règlement déclaré, facture HTML/PDF,
reprise après coupure, retrait du client et fin de tournée. L’audit porte sur le
code local et des données de test isolées, pas sur l’état du serveur de production.

| Étape | Contrôle et résultat |
| --- | --- |
| Sélection et accès | Affectation au commercial vérifiée pour les tournées actives ; vendeurs étrangers et clients d’une autre tournée active refusés. Sans tournée active, la vente normale reste autorisée (complément ci-dessous). |
| Scan | Verrou client/type/chapelet/cartes ; format, type, quantité et disponibilité contrôlés avant enregistrement ; aucun renvoi automatique après erreur réseau. |
| Cadeaux | Premiers N chapelets par client/type/tournée ; quatre gratuits puis cinquième payant testés ; prix de référence figé, icône cadeau, prix barré et animation après succès serveur. |
| Fin du quota | Corrigé : épuiser le quota cadeau ne retire plus prématurément le client pendant le scan. |
| Récapitulatif | Sélection figée et empreinte recalculée côté serveur ; l’identifiant de tournée entre maintenant dans l’empreinte ; changement d’affectation ou de montant refusé. |
| Consentement | Confirmation explicite de la remise physique ; absence de consentement ou jeton CSRF invalide refusée sans facture. |
| Règlement | Espèces, carte TPE, chèque ou virement déclarés ; payé uniquement si encaissement intégral confirmé ; gratuité à zéro sans encaissement. Aucun débit Stripe dans ce parcours terrain. |
| Facture | Lignes gratuites et payantes distinctes ; mode de paiement présent ; HTML et PDF restent accessibles au vendeur propriétaire après retrait du client. |
| Reprise | Référence conservée avant le POST ; lecture du reçu après réponse perdue ; même référence = même facture ; changement de règlement refusé sur un reçu existant. |
| Transactions | Échec de numérotation et erreur injectée lors de la sauvegarde de visite : aucune facture, aucun reçu ni état de visite partiellement enregistré. |
| Concurrence | Même référence, références différentes, concurrence avec génération mensuelle et trois derniers clients d’une tournée : absence de doublon et fin de tournée vérifiées sous MySQL. |
| Facturation mensuelle | Les ventes déjà facturées immédiatement sont exclues ; une seule liaison facture-commande par vente. |
| Écran après succès | Corrigé : tableau de bord/listes rechargés en lecture ; scanner arrêté après visite terminée pour éviter une erreur d’accès trompeuse. |

### Points à connaître

- **Tarif HT/TTC hérité à confirmer métier** : le parcours terrain traite le
  montant du scan comme HT. Par exemple 100 € enregistrés donnent 120 € TTC dans
  les données de test au taux existant. Les écrans de scan précisent maintenant
  « HT ». Le calcul existant et les factures historiques n’ont pas été repricés.
  Il faut confirmer si le prix catalogue doit être HT ou TTC avant toute évolution
  commune aux ventes terrain et aux commandes revendeur.
- **Historique** : aucune tournée n’est inventée pour les anciens scans sans
  rattachement fiable. Une vente explicitement rattachée à une autre tournée
  bloque le récapitulatif et demande une vérification d’affectation. Les reçus
  antérieurs restent lisibles ; la migration n’en déduit pas de fin de visite.
- **Commandes en ligne en préparation** : elles se traitent dans le module
  Commandes, indépendamment de la vente terrain. La fin de visite ne les valide
  pas et ne les facture pas une seconde fois.
- **Connexion** : le précontrôle prouve que le serveur répond à cet instant ;
  une coupure pendant l’écriture reste possible. La transaction et le reçu
  permettent alors une vérification et une reprise sans double facturation.

## Vérifications réalisées

- Suite PHP ciblée : 117 cas, 1 148 assertions ; 112 exécutés avec succès et
  5 courses MySQL volontairement ignorées dans la passe SQLite.
- Les 4 courses de facturation ont été exécutées séparément sur une base MySQL
  temporaire : 4 tests, 31 assertions, tous réussis. La course de quota cadeau
  a également réussi séparément : 1 test, 8 assertions.
- Suite JavaScript : 110 tests réussis, dont les pertes réseau, doubles clics,
  reprises, nettoyage des animations et arrêt du scanner terminé.
- Conteneur Symfony, templates modifiés et migration additive contrôlés.
- Navigateur sur une base SQLite distincte : quatrième cadeau, cinquième payant,
  consentement, virement à encaisser, facture mixte de 120 € TTC, client retiré,
  compteurs à 0 client / 0 tournée active / 1 tournée terminée. Aucun message
  d’erreur JavaScript observé sur ce parcours. Aucun paiement externe effectué.

## Déploiement

### Complément : vente sans tournée

Après clarification, le parcours n’impose plus de tournée pour vendre. L’accès
« Vente hors tournée » propose les revendeurs validés qui ne sont pas dans une
tournée active. La liste des visites de tournée et ses compteurs restent distincts.
Le scan, le récapitulatif et la facture acceptent une tournée absente.

- Aucun cadeau ni palier de tournée n’est appliqué aux nouveaux scans hors tournée.
- Aucun cadeau d’une future tournée n’est consommé ; aucun rattachement n’est
  déduit de la zone ou d’une ancienne tournée. Les cadeaux historiques déjà
  figés restent facturés à zéro.
- Le tarif catalogue normal s’applique, y compris si ce tarif est zéro. Un type
  exclusivement cadeau reste réservé aux tournées.
- La facturation hors tournée ne modifie pas l’affectation ou la clôture d’une
  tournée. Le client peut recevoir une autre vente normale immédiatement.
- La sélection du client, la recherche et la pagination conservent le mode choisi.
- Le récapitulatif vérifie en batch les tournées actives : sept requêtes au plus
  pour une page avec cadeaux, sans requête par client.

Vérification complémentaire : **125 tests PHP / 1 196 assertions réussis** ;
trois courses MySQL hors tournée / 21 assertions réussies (même référence,
références différentes et concurrence avec la génération mensuelle). Les quatre
courses en tournée restent validées. Le navigateur a confirmé une vente normale
payante, sa facture en espèces et une nouvelle vente normale après facturation,
avec zéro quota cadeau et sans erreur JavaScript. Aucune nouvelle migration
n’est nécessaire pour ce complément.

Migration additive `Version20261210200000`, appliquée en local. Pour le serveur,
déployer la branche avec les migrations précédentes, puis exécuter les migrations
en production, vider le cache et compiler les assets selon la procédure habituelle.
Le serveur de production n’a pas été modifié pendant cet audit.

Les bases MySQL utilisées pour les courses portent exclusivement le préfixe
`symboost_audit_test_` et sont supprimées par les tests. Les tests fonctionnels
utilisent SQLite en mémoire ; la démonstration navigateur utilise son propre
fichier SQLite. Aucun reset de la base applicative n’a été exécuté.
