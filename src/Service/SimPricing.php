<?php

namespace App\Service;

use App\Entity\SimType;
use App\Entity\User;

final class SimPricing
{
    /** Unit prices are rounded once to cents, then multiplied by the SIM count. */
    public function forUser(User $user, SimType $type): array
    {
        $base = $this->baseUnitPriceCents($type);
        $discount = $type->isGiftOnly() ? 0 : ($user->getQuotas()?->getDiscountBasisPoints() ?? 0);
        return ['baseUnitPriceCents' => $base, 'discountBasisPoints' => $discount, 'unitPriceCents' => intdiv($base * (10000 - $discount) + 5000, 10000)];
    }

    public function baseUnitPriceCents(SimType $type): int
    {
        $price = str_replace(',', '.', trim((string) $type->getPrix()));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $price)) throw new \DomainException('Le tarif de '.$type->getNom().' doit être vérifié par votre distributeur.');
        return (int) round((float) $price * 100);
    }
}
