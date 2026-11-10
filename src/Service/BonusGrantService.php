<?php

namespace App\Service;

use App\Entity\Bonus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class BonusGrantService
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function grant(Bonus $bonus): void
    {
        $this->manager->wrapInTransaction(function () use ($bonus): void {
            $user = $bonus->getUser();
            if ($user === null || $user->getId() === null || $bonus->getId() !== null) throw new \DomainException('Cette attribution de bonus est invalide.');
            $this->manager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            if ($user->getType() !== 'Revendeur' || !$user->isVerified() || !$user->getCodeClient()) throw new \DomainException('Choisissez un revendeur actif.');
            $value = filter_var($bonus->getValeur(), FILTER_VALIDATE_INT, ['options' => ['min_range' => 10, 'max_range' => 500]]);
            if ($value === false) throw new \DomainException('Le bonus doit être compris entre 10 et 500 euros.');
            $balance = str_replace(',', '.', (string) $user->getTotalBonus());
            if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $balance)) throw new \DomainException('Le solde de bonus doit être vérifié.');
            $cents = (int) round((float) $balance * 100) + $value * 100;
            $user->setTotalBonus(number_format($cents / 100, 2, '.', ''));
            $bonus->startConsumptionTracking();
            $this->manager->persist($bonus);
        });
    }
}
