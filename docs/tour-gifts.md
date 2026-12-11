# Chapelets offerts par tournée

Le champ « Quota de chapelets offerts » indique combien de premiers chapelets
d’un type sont gratuits pour chaque client, dans chaque tournée. Avec 4,
les scans 1 à 4 valent zéro ; le scan 5 et les suivants utilisent le tarif
terrain habituel. Le quota n’exige pas « Réservé aux cadeaux ». Cette case garde
son rôle distinct : un type exclusivement cadeau reste exclu des commandes
revendeur et ne peut pas être vendu après épuisement de son quota offert.

Cette règle exige une tournée active affectée au client. Sans tournée, le
commercial peut faire une vente normale depuis « Vente hors tournée » ; le quota
cadeau et les paliers de tournée ne sont pas utilisés. Une tournée terminée ou
clôturée n’ouvre aucun droit à un nouveau cadeau. Les anciens cadeaux déjà figés
sur leurs commandes conservent leur gratuité lors de la facturation.

## Comptage et tarifs

Chaque nouveau scan conserve dans la commande sa tournée (`field_tour_id`),
sa gratuité (`field_gift`) et son prix de référence en centimes
(`field_reference_cents`). Une commande de ce parcours représente un chapelet
entier. Le compteur utilise les commandes du même client, du même type et de la
même tournée, y compris les commandes déjà facturées. Il ignore les commandes
comptoir, revendeur et les autres tournées. Une nouvelle tournée commence donc
à zéro sans modifier les commandes précédentes ni le compteur tarifaire historique.

La décision est prise côté serveur dans `BundleReservation`, après verrouillage
du client et du stock. Deux scans concurrents du dernier cadeau ne peuvent pas
tous deux devenir gratuits. Un doublon ou un scan de stock incomplet ne consomme
aucun cadeau. Les usages historiques restent disponibles pour les paliers de
tarifs existants mais ne déterminent plus les cadeaux d’une nouvelle tournée.

Les prix unitaires et le total d’une commande offerte valent zéro ; le prix de
référence correspond au tarif terrain calculé avant gratuité et reste figé après
une modification du catalogue. Le scan gratuit est enregistré comme une vente
terrain normale avec un indicateur distinct des cadeaux surprises. La facture
sépare les lignes offertes à zéro et les lignes payantes du même type ; les
lignes offertes portent la mention « Offert en tournée » dans le détail et le PDF.

## Remise sur la facture

Pour les nouvelles factures, la valeur HT connue au scan est figée sur chaque
ligne offerte dans `ligne_facture.offered_discount_ht_cents`. Le détail partagé
par l’administration, le commercial et le client, ainsi que le PDF, affichent
le prix de référence, une remise de 100 %, le montant initial barré et le net
à zéro. Le récapitulatif distingue le total avant remise, la remise commerciale
et le total HT net ; les montants comptables HT, TVA et TTC restent inchangés.

Exemple : quatre chapelets d’une valeur totale de 100 € HT et un chapelet payant
de 25 € HT donnent 125 € HT avant remise, −100 € HT de remise et 25 € HT net.
Une facture entièrement offerte indique explicitement qu’aucun montant n’est à
régler. Ce parcours ne génère pas d’avoir automatique.

La valeur provient exclusivement du prix figé dans la commande, jamais du
catalogue courant. Les anciennes lignes dont la référence est inconnue restent
à zéro et sont séparées des lignes dont la valeur est connue. La migration
`Version20261210220000` ajoute uniquement une colonne à zéro sur les factures
existantes ; elle ne recalcule aucun document émis. Un retour arrière destructeur
est bloqué dès que des valeurs de remise sont enregistrées.

Vérifications du 11 décembre 2026 : factures mixtes et entièrement offertes,
catalogue modifié après scan, valeur historique absente, vrai prix à zéro,
changement de référence entre récapitulatif et validation, persistance de la
remise et absence d’avoir. Une course MySQL réelle de trois validations identiques
confirme une seule facture et une remise agrégée supérieure à 2³¹ centimes.
Les deux PDF de démonstration ont été rendus en images et contrôlés visuellement.

## Présentation et animation

Une carte offerte affiche une icône cadeau près du numéro, le prix de référence
barré s’il est positif, et le montant nul en vert. Le retour du scanner annonce
« Chapelet offert ! ». Les confettis utilisent le composant commun de l’espace
revendeur, avec les mêmes couleurs et particules. Le canvas est attaché au
dialogue actif pour rester visible dans les fiches AJAX en plein écran.

L’animation se déclenche exclusivement après un POST confirmé par le serveur,
jamais au chargement de la liste, après un échec réseau ou une réponse répétée
pour la même commande. Elle respecte la réduction des animations et nettoie
son canvas à la fin ou à la sortie de l’écran. Une erreur graphique ne doit
pas transformer un scan déjà enregistré en erreur métier.

## Migration et historique

`Version20261210160000` ajoute uniquement trois colonnes et un index. Elle ne
réattribue pas les anciennes ventes à une tournée supposée et ne change aucun
ancien montant. La règle s’applique aux nouveaux scans rattachés explicitement
à leur tournée ; les anciens scans sans rattachement fiable ne sont pas déduits
du nouveau compteur. Un retour arrière destructeur est bloqué dès que ces
données existent. La migration a été appliquée localement, pas sur le serveur.

## Vérifications

Les tests couvrent les quatre premiers cadeaux et le cinquième payant, la
facturation mixte, le maintien du compteur après facturation, les autres clients
et types, une nouvelle tournée, l’historique non rattaché, les doublons, le
rollback du stock et les types exclusivement cadeaux ou simplement à zéro euro.
Une course MySQL réelle lance trois scans simultanés pour un seul cadeau.
Les tests JavaScript contrôlent le rendu, l’animation, son nettoyage et la
réduction des mouvements. Le navigateur a confirmé le quatrième cadeau avec
confettis dans la fiche AJAX et le cinquième payant, sur une base SQLite isolée.
