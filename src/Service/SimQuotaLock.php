<?php

namespace App\Service;

use App\Entity\{User, SimType};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, PersistentCollection};

/** Re-read associations as well as scalar fields after acquiring the account lock. */
final class SimQuotaLock
{
    public function __construct(private readonly EntityManagerInterface $manager) {}
    public function user(User $user): void
    {
        $this->manager->refresh($user, LockMode::PESSIMISTIC_WRITE);
        if ($user->getQuotas() !== null) $this->manager->refresh($user->getQuotas(), LockMode::PESSIMISTIC_READ);
        $usages = $user->getSimUsages();
        if ($usages instanceof PersistentCollection) $usages->setInitialized(false);
        foreach ($usages as $usage) if ($usage->getId() !== null) $this->manager->refresh($usage);
    }
    public function type(SimType $type): void
    {
        $this->manager->refresh($type, LockMode::PESSIMISTIC_READ);
        $limits = $type->getQuotaLimits();
        if ($limits instanceof PersistentCollection) $limits->setInitialized(false);
        foreach ($limits as $limit) if ($limit->getId() !== null) $this->manager->refresh($limit, LockMode::PESSIMISTIC_READ);
    }
}
