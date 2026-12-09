<?php

namespace App\Service;

use App\Entity\CarteSim;
use App\Entity\Chapelet;
use App\Entity\Commande;
use App\Entity\CommandeItem;
use App\Entity\LigneFacture;
use App\Entity\LignesCommande;
use App\Entity\Limitation;
use App\Entity\PendingSimCards;
use App\Entity\SimType;
use App\Entity\SurpriseCampaign;
use App\Entity\Usage;
use App\Entity\UserSimUsage;
use Doctrine\ORM\EntityManagerInterface;

/** Shared by the catalogue and the transactional deletion, without loading collections per row. */
final class SimTypeDeletionGuard
{
    private const REFERENCES = [
        [Chapelet::class, 'typeCartes', 'des chapelets'],
        [CarteSim::class, 'type', 'des cartes SIM'],
        [PendingSimCards::class, 'type', 'des cartes SIM en attente'],
        [Commande::class, 'TypeSim', 'des commandes'],
        [CommandeItem::class, 'simType', 'des commandes'],
        [\App\Entity\OrderCheckoutItem::class, 'simType', 'des paiements ou réservations de commande'],
        [LignesCommande::class, 'typeSim', 'des lignes de commande'],
        [SurpriseCampaign::class, 'simType', 'des campagnes de cadeaux'],
        [Usage::class, 'type', 'des consommations'],
        [UserSimUsage::class, 'simType', 'des consommations ou bonus'],
        [Limitation::class, 'typeCarte', 'des règles tarifaires'],
    ];

    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function reasonFor(SimType $type): ?string
    {
        return $this->reasonsFor([$type])[$type->getId()] ?? null;
    }

    /** @param list<SimType> $types
     *  @return array<int, string> Only types whose deletion is blocked.
     */
    public function reasonsFor(array $types): array
    {
        $ids = array_values(array_filter(array_map(static fn (SimType $type): ?int => $type->getId(), $types)));
        if ($ids === []) return [];

        $references = [];
        foreach (self::REFERENCES as [$entity, $association, $label]) {
            $query = $this->manager->createQueryBuilder()
                ->select('DISTINCT IDENTITY(r.'.$association.') AS typeId')->from($entity, 'r')
                ->where('r.'.$association.' IN (:ids)')->setParameter('ids', $ids);
            // Quota configuration and automatically created, empty counters are not activity.
            if ($entity === UserSimUsage::class) {
                $query->andWhere('r.used <> 0 OR r.bonusChapelets <> 0 OR r.bonusTtcCents <> 0');
            }
            foreach ($query->getQuery()->getScalarResult() as $row) {
                $references[(int) $row['typeId']][$label] = true;
            }
        }

        // Legacy invoice lines store the type's label (sometimes truncated to 20 characters),
        // rather than a foreign key. They must still protect the billing history.
        $invoiced = $this->manager->createQueryBuilder()->select('DISTINCT t.id AS typeId')
            ->from(SimType::class, 't')->innerJoin(LigneFacture::class, 'l', 'WITH',
                'l.typeCarteSim = t.nom OR l.typeCarteSim = SUBSTRING(t.nom, 1, 20) OR l.typeCarteSim = t.code')
            ->where('t.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->getScalarResult();
        foreach ($invoiced as $row) $references[(int) $row['typeId']]['des factures ou avoirs'] = true;

        $reasons = [];
        foreach ($references as $id => $labels) {
            // Keep the hover message short: one concrete attachment is sufficient to explain the lock.
            $reasons[$id] = 'Suppression impossible : ce type est rattaché à '.array_key_first($labels).'.';
        }
        return $reasons;
    }
}
