<?php

namespace App\Service;

use App\Entity\SimType;
use App\Repository\LimitationRepository;

/** Cumulative SIM thresholds for tour sales only; independent of reseller order quotas. */
final class TourPricing
{
    public function __construct(private readonly LimitationRepository $tiers, private readonly SimPricing $pricing) {}

    /** @return array{totalCents: int, unitPricesCents: list<int>, tariff: ?array} */
    public function quote(SimType $type, int $used, int $quantity): array
    {
        if ($used < 0 || $quantity < 1 || $quantity > 1000) throw new \DomainException('La consommation ou la quantité de tournée est invalide.');
        $tiers = $this->tiers->findBy(['typeCarte' => $type], ['limite' => 'ASC', 'id' => 'ASC']);
        $previous = 0;
        $prices = [];
        $applied = [];
        foreach ($tiers as $tier) {
            $threshold = $tier->getLimite();
            $price = $tier->getPrix();
            if ($threshold === null || $threshold <= $previous || $price === null || !is_finite($price) || $price < 0 || $price > 9999999.99 || abs($price * 100 - round($price * 100)) > .0001) {
                throw new \DomainException('Les paliers de tournée de '.$type->getNom().' sont invalides ou en double. Contactez votre administrateur.');
            }
            $previous = $threshold;
            $units = min(max(0, $threshold - $used), $quantity - count($prices));
            if ($units > 0) {
                $applied[] = ['from' => $used + 1, 'to' => $used + $units, 'quantity' => $units, 'unitPriceCents' => (int) round($price * 100)];
                $prices = array_merge($prices, array_fill(0, $units, (int) round($price * 100)));
                $used += $units;
            }
        }
        $catalogueQuantity = $quantity - count($prices);
        $catalogueUnitPrice = $this->pricing->baseUnitPriceCents($type);
        $prices = array_merge($prices, array_fill(0, $catalogueQuantity, $catalogueUnitPrice));
        $total = array_sum($prices);
        return ['totalCents' => $total, 'unitPricesCents' => $prices, 'tariff' => $applied === [] ? null : [
            'version' => 1, 'totalCents' => $total, 'tiers' => $applied,
            'catalogueQuantity' => $catalogueQuantity, 'catalogueUnitPriceCents' => $catalogueUnitPrice,
        ]];
    }
}
