<?php

namespace App\Service;

use App\Entity\{Commande, SimType, Tournee, User};
use Doctrine\ORM\EntityManagerInterface;

/** Called under BundleReservation's client lock; a scan always represents one complete bundle. */
final class FieldSalePricing
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly TourPricing $pricing, private readonly SimPricing $basePricing) {}

    public function quote(User $client, ?Tournee $tour, SimType $type, int $used, int $quantity): array
    {
        if (!$this->manager->getConnection()->isTransactionActive()) throw new \LogicException('Le tarif terrain exige le verrou transactionnel du client.');
        if ($tour === null) {
            if ($type->isGiftOnly()) throw new \DomainException('Ce type est réservé aux cadeaux de tournée. Choisissez un type disponible à la vente.');
            if ($quantity < 1 || $quantity > 1000) throw new \DomainException('La quantité de cartes est invalide.');
            $unitPrice = $this->basePricing->baseUnitPriceCents($type);
            return ['offered' => false, 'referenceCents' => $unitPrice * $quantity, 'remainingChapelets' => 0, 'tariff' => null,
                'totalCents' => $unitPrice * $quantity, 'unitPricesCents' => array_fill(0, $quantity, $unitPrice)];
        }
        $scanned = (int) $this->manager->createQueryBuilder()->select('COUNT(o.id)')->from(Commande::class, 'o')
            ->where('o.user = :client AND o.fieldTour = :tour AND o.TypeSim = :type AND o.canalVente = :channel AND o.status <> :cancelled')
            ->setParameter('client', $client)->setParameter('tour', $tour)->setParameter('type', $type)
            ->setParameter('channel', Commande::CANAL_TERRAIN)->setParameter('cancelled', 'annulee')->getQuery()->getSingleScalarResult();
        $limit = max(0, (int) $type->getQuotaSimOffertes());
        $offered = $scanned < $limit;
        if ($type->isGiftOnly() && !$offered) throw new \DomainException('Le quota de chapelets offerts pour ce type est atteint ou non configuré pour cette tournée.');
        $normal = $this->pricing->quote($type, $used, $quantity);
        return ['offered' => $offered, 'referenceCents' => $normal['totalCents'],
            'tariff' => $offered ? null : $normal['tariff'],
            'remainingChapelets' => max(0, $limit - $scanned - 1),
            'totalCents' => $offered ? 0 : $normal['totalCents'],
            'unitPricesCents' => $offered ? array_fill(0, $quantity, 0) : $normal['unitPricesCents']];
    }
}
