<?php

namespace App\Service;

use App\Entity\SimType;
use App\Entity\User;

class SimOrderAvailability
{
    public function getDenomination(SimType $simType): ?int
    {
        foreach ([$simType->getCode(), $simType->getNom()] as $value) {
            $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $value) ?? '');

            if (str_contains($normalized, 'offert')) {
                return null;
            }

            if (preg_match('/(20|15|10|05|5)$/', $normalized, $matches)) {
                return (int) $matches[1];
            }
        }

        return null;
    }

    public function getRemainingChapelets(User $user, SimType $simType): int
    {
        $quota = $user->getQuotas();
        $denomination = $this->getDenomination($simType);

        if (null === $quota || null === $denomination) {
            return 0;
        }

        [$allowed, $used] = match ($denomination) {
            5 => [(int) $quota->getSim5Quota(), (int) $user->getSim5Usage()],
            10 => [(int) $quota->getSim10Quota(), (int) $user->getSim10Usage()],
            15 => [(int) $quota->getSim15Quota(), (int) $user->getSim15Usage()],
            20 => [(int) $quota->getSim20Quota(), (int) $user->getSim20Usage()],
        };

        return max(0, $allowed - $used);
    }

    public function isOrderable(SimType $simType): bool
    {
        return null !== $this->getDenomination($simType);
    }
}
