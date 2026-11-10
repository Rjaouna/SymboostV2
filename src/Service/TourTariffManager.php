<?php

namespace App\Service;

use App\Entity\{Limitation, SimType};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class TourTariffManager
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function save(Limitation $tier, int $threshold, float $price): void
    {
        if ($threshold < 1 || $threshold > 1000000000 || !is_finite($price) || $price < 0 || $price > 9999999.99 || abs($price * 100 - round($price * 100)) > .0001) throw new \DomainException('Renseignez un seuil positif et un prix valide avec deux décimales maximum.');
        $this->manager->wrapInTransaction(function () use ($tier, $threshold, $price): void {
            $type = $tier->getTypeCarte();
            if ($type === null) throw new \DomainException('Sélectionnez un type de carte.');
            $original = $this->manager->getUnitOfWork()->getOriginalEntityData($tier)['typeCarte'] ?? null;
            $types = [$type->getId() => $type];
            if ($original instanceof SimType) $types[$original->getId()] = $original;
            ksort($types);
            foreach ($types as $candidate) $this->manager->refresh($candidate, LockMode::PESSIMISTIC_WRITE);
            $duplicate = $this->manager->createQueryBuilder()->select('l')->from(Limitation::class, 'l')
                ->where('l.typeCarte = :type AND l.limite = :threshold')->setParameter('type', $type)->setParameter('threshold', $threshold);
            if ($tier->getId() !== null) $duplicate->andWhere('l.id != :id')->setParameter('id', $tier->getId());
            if ($duplicate->setMaxResults(1)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult() !== null) throw new \DomainException('Un palier existe déjà à ce seuil pour ce type de carte. Modifiez le palier existant.');
            $tier->setLimite($threshold)->setPrix($price);
            $this->manager->persist($tier);
        });
    }

    public function remove(Limitation $tier): void
    {
        $this->manager->wrapInTransaction(function () use ($tier): void {
            $type = $tier->getTypeCarte();
            if ($type !== null) $this->manager->refresh($type, LockMode::PESSIMISTIC_WRITE);
            $this->manager->refresh($tier, LockMode::PESSIMISTIC_WRITE);
            if ($type?->getId() !== $tier->getTypeCarte()?->getId()) throw new \DomainException('Ce palier a changé de type. Rouvrez sa fiche.');
            $this->manager->remove($tier);
        });
    }
}
