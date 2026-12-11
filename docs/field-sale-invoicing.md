# Facturation immédiate des ventes terrain

Le bouton « Valider la livraison » ouvre une modale native accessible à deux
étapes : vérification des cartes remises, puis choix du mode et de l’état du
règlement. Le commercial confirme explicitement la remise physique. Une animation
coulissante accompagne les étapes, sans imposer de geste tactile ; elle est
désactivée avec `prefers-reduced-motion`.

Espèces, carte sur TPE, chèque et virement sont des modes déclaratifs. Ce parcours
ne débite aucune carte et ne contacte pas Stripe. « Paiement reçu » exige la
confirmation d’un encaissement intégral ; « À encaisser » produit une facture
non payée, sans date de règlement. Une vente gratuite produit une facture à zéro
avec « Sans paiement ».

## Données et cohérence

Les chapelets offerts en tournée sont facturés avec leur valeur de référence
figée et une remise de 100 % visible dans le détail et le PDF. Les montants
comptables restent nets et aucun avoir de tournée n’est créé. La remise entre
dans l’empreinte du récapitulatif, même lorsque le total net est zéro.
Voir [`tour-gifts.md`](tour-gifts.md). La présentation nécessite la migration
additive `Version20261210220000`, appliquée en local ; le serveur n’a pas été modifié.

La sélection contient exclusivement les IDs affichés au départ de la validation.
Un autre scan intervenant ensuite n’est pas ajouté silencieusement. La lecture
de contrôle utilise le même constructeur de lignes que la facturation mensuelle,
y compris sa TVA et les prix historiques. Les anciens scans terrain stockent
des montants HT ; les règles de prix et d’arrondi ne sont pas modifiées.

Le récapitulatif est vérifié à l’ouverture puis immédiatement avant le POST.
L’empreinte est recalculée côté serveur sous verrou : tout changement de montant,
de quantité ou de sélection exige une nouvelle confirmation.

La création prend un mutex de visite par tournée, puis verrouille le client et
les ventes. Ce mutex est distinct de la ligne tournée consultée par les scanners,
pour préserver leur ordre client → type → stock. Facture, numérotation, lignes, rattachements,
confirmation de livraison, état facturé et reçu idempotent participent à une
transaction unique. Les ventes facturées ne sont plus éligibles au traitement
mensuel. La contrainte unique `invoice_order_link.order_id` empêche également
de facturer deux fois une vente avec deux références différentes.

Les nouveaux scans rattachent explicitement le compte vendeur à
`commande.field_seller_id`. Les anciens scans sans rattachement restent utilisables
seulement si leur nom de vendeur identifie un compte sans ambiguïté. Aucun ancien
rattachement n’est inventé pendant la migration.

## Coupures réseau et accès

Le navigateur conserve la référence et le corps de la tentative avant l’envoi.
Un rechargement effectue uniquement une lecture du résultat. Une reprise manuelle
vérifie d’abord ce résultat et renvoie la même référence avec le même règlement.
Aucune mutation n’est rejouée automatiquement. L’absence momentanée d’un reçu
ne signifie pas que le premier POST a échoué.

Le reçu `field_sale_invoice` et la facture sont enregistrés ensemble. Son accès
est lié aux IDs du client et du commercial, même après détachement de la tournée.
Le commercial peut consulter et télécharger uniquement les factures de ce
parcours qu’il a créées ; les accès admin et client restent disponibles.
Les actions utilisent le CSRF du client. Les réponses de prévisualisation et
de vérification ne sont jamais mises en cache.

## Déploiement

Appliquer la migration `Version20261210120000` après installation des dépendances
du dépôt, puis régénérer le cache et compiler les assets. La migration ajoute une
table et une colonne nullable sans supprimer de données. Le retour arrière est
bloqué dès qu’un reçu ou un rattachement vendeur existe afin de conserver les
garanties de reprise.

Les vérifications automatisées couvrent les paiements reçus/en attente, le zéro,
les droits et homonymes, le PDF, les reprises, les doublons, les changements de
montant, le CSRF et le rollback d’une erreur de numérotation. Les scénarios JS
couvrent notamment le précontrôle réseau, la réponse perdue, le rechargement et
l’absence de renvoi automatique.

La concurrence MySQL est également testée avec trois processus : même référence,
références différentes sur les mêmes ventes, et compétition avec la génération
mensuelle. Ces tests créent exclusivement une base temporaire
`symboost_audit_test_*`, puis la suppriment après vérification ; ils ne modifient
aucune vente de la base applicative.

## Fin de visite

La tournée est facultative. Depuis « Vente hors tournée », un commercial peut
vendre à un revendeur validé sans tournée active. Les scans utilisent le prix
catalogue, sans quota cadeau ni paliers réservés aux tournées. Ils restent sans
rattachement de tournée et ne consomment pas les cadeaux d’une future tournée.
La facture et ses reprises fonctionnent normalement ; aucune tournée n’est
terminée et l’état d’affectation du client est conservé. La date de visite est
actualisée. Un type normal à zéro euro reste autorisé ; un type exclusivement
cadeau ne peut pas être distribué hors tournée.

La liste « Clients de mes tournées » conserve uniquement les visites actives à
effectuer ; les clients déjà servis peuvent être retrouvés en vente hors tournée.
Un client affecté à la tournée active d’un autre commercial reste inaccessible.

Pour une vente dans une tournée active, la facture, le retrait du client de sa tournée, la date de visite et l’état livré
sont enregistrés dans la même transaction. Le dernier client termine la tournée,
y compris avec un règlement à encaisser ou une facture gratuite. Atteindre le
quota cadeau ne termine plus la visite pendant le scan.

Si une vente supplémentaire reste à facturer, la facture porte uniquement sur
la sélection confirmée et la visite reste ouverte. La dernière facture termine
alors la visite. Le reçu conserve `tourId` et `visitCompleted` : rejouer une
ancienne validation ne retire jamais un client d’une nouvelle tournée.

Le tableau de bord et les listes s’actualisent en lecture après succès. Le
scanner terminé cesse de consulter une ressource dont l’accès vient d’être fermé.
Pour une visite déjà facturée avant ce correctif, le formulaire de fin de visite
de la tournée est aussi accessible au commercial affecté. Il refuse de masquer
des ventes terrain encore non facturées. Aucun rattrapage historique automatique
n’est effectué à partir des dates ou montants des factures.

Migration additive : `Version20261210200000`. Voir le rapport
[`audits/2026-12-10-parcours-terrain.md`](audits/2026-12-10-parcours-terrain.md).

## Vérification du 10 décembre 2026

- 64 tests PHP ciblés : 922 assertions ; 3 courses MySQL réelles : 21 assertions.
- Suite JavaScript existante et nouveaux scénarios réseau validés.
- Templates Twig et conteneur Symfony valides.
- Parcours navigateur complet sur une base SQLite séparée : confirmation de la
  remise, sélection Espèces / paiement reçu, POST AJAX, ouverture de la facture,
  mode de paiement présent et net à payer à zéro. Aucun paiement externe effectué.
- Contrôle responsive à 390 pixels : en-tête et actions fixes, contenu défilant
  dans la modale, sans débordement horizontal.
- Migration additive appliquée en local ; le serveur en ligne n’a pas été modifié.
