<?php

namespace App\Service;

use App\Entity\SimType;
use App\Entity\User;

class SimOrderAvailability
{
    public function __construct(private readonly SimPricing $pricing = new SimPricing(), private readonly ?CheckoutQuotaReservations $reservations = null) {}

    /** Artwork compatibility only. Never used to grant or consume quota. */
    public function getDenomination(SimType $type): ?int
    {
        foreach ([$type->getCode(), $type->getNom()] as $value) {
            $value = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $value) ?? '');
            if (preg_match('/^(?:cartes?sim[e]?|sim)(05|5|10|15|20)$/D', $value, $matches)) return (int) $matches[1];
        }
        return null;
    }

    public function isOrderable(SimType $type): bool { return !$type->isGiftOnly(); }
    public function resetReservations(User $user): void { $this->reservations?->clear($user); }

    public function getQuotaBalance(User $user, SimType $type): array
    {
        $limit = $type->limitFor($user->getQuotas());
        $used = $user->usageFor($type)?->getUsed() ?? 0;
        $allowed = $limit?->getChapelets() ?? 0;
        $reserved = (int) ($this->reservations?->forUser($user)[$type->getId()] ?? 0);
        return ['configured' => $limit !== null, 'limit' => $allowed, 'used' => max(0, $used), 'bonusAvailable' => max(0, -$used),
            'remaining' => $this->isOrderable($type) && $allowed > 0 ? max(0, $allowed - $used - $reserved) : 0];
    }

    public function getRemainingChapelets(User $user, SimType $type): int { return $this->getQuotaBalance($user, $type)['remaining']; }

    public function option(User $user, SimType $type): array
    {
        $balance = $this->getQuotaBalance($user, $type);
        $reason = !$this->isOrderable($type) ? 'Réservé aux cadeaux' : (!$balance['configured'] ? 'Quota non attribué pour ce type'
            : ($balance['limit'] === 0 ? 'Type non autorisé pour votre quota' : ($balance['remaining'] === 0 ? 'Quota épuisé' : '')));
        try { $price = $this->pricing->forUser($user, $type); }
        catch (\DomainException) {
            $price = ['baseUnitPriceCents' => 0, 'unitPriceCents' => 0, 'discountBasisPoints' => 0];
            if ($reason === '') $reason = 'Tarif à configurer';
        }
        return ['type' => $type, 'cardsPerBundle' => $type->getCardsPerBundle(), 'bucket' => $type->getId(), 'reason' => $reason, 'remaining' => $reason === '' ? $balance['remaining'] : 0] + $price;
    }
}
