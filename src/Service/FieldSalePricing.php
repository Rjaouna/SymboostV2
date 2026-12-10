<?php

namespace App\Service;

use App\Entity\{Commande, SimType, Tournee, User};
use Doctrine\ORM\EntityManagerInterface;

/** Called under BundleReservation's client lock; a scan always represents one complete bundle. */
final class FieldSalePricing
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly TourPricing $pricing) {}

    public function quote(User $client, Tournee $tour, SimType $type, int $used, int $quantity): array
    {
        if (!$this->manager->getConnection()->isTransactionActive()) throw new \LogicException('Le tarif terrain exige le verrou transactionnel du client.');
        $scanned = (int) $this->manager->createQueryBuilder()->select('COUNT(o.id)')->from(Commande::class, 'o')
            ->where('o.user = :client AND o.fieldTour = :tour AND o.TypeSim = :type AND o.canalVente = :channel')
            ->setParameter('client', $client)->setParameter('tour', $tour)->setParameter('type', $type)
            ->setParameter('channel', Commande::CANAL_TERRAIN)->getQuery()->getSingleScalarResult();
        $limit = max(0, (int) $type->getQuotaSimOffertes());
        $offered = $scanned < $limit;
        if ($type->isGiftOnly() && !$offered) throw new \DomainException('Le quota de chapelets offerts pour ce type est atteint ou non configuré pour cette tournée.');
        $normal = $this->pricing->quote($type, $used, $quantity);
        return ['offered' => $offered, 'referenceCents' => $normal['totalCents'],
            'remainingChapelets' => max(0, $limit - $scanned - 1),
            'totalCents' => $offered ? 0 : $normal['totalCents'],
            'unitPricesCents' => $offered ? array_fill(0, $quantity, 0) : $normal['unitPricesCents']];
    }
}
