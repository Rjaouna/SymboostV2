<?php

namespace App\Service;

use App\Entity\SimType;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class SimUsageUpdater
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly SimOrderAvailability $availability) {}

    /** The caller locks the user and commits consumption together with its order. */
    public function updateSimUsage(User $user, SimType $type, int $quantity): void
    {
        if (!$this->availability->isOrderable($type)) throw new \DomainException('Ce type est réservé aux cadeaux.');
        $user->usageFor($type, true)->consume($quantity);
        $this->entityManager->persist($user);
    }
}
