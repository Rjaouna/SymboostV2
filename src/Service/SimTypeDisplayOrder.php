<?php

namespace App\Service;

use App\Entity\SimType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class SimTypeDisplayOrder
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    /** @param list<int> $before @param list<int> $after */
    public function reorder(array $before, array $after): bool
    {
        return $this->manager->wrapInTransaction(function () use ($before, $after): bool {
            $types = $this->manager->createQueryBuilder()->select('t')->from(SimType::class, 't')
                ->orderBy('t.displayPosition', 'ASC')->addOrderBy('t.nom', 'ASC')->addOrderBy('t.id', 'ASC')
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
            $selected = array_fill_keys($before, true);
            $current = $byId = [];
            foreach ($types as $type) {
                $byId[$type->getId()] = $type;
                if (isset($selected[$type->getId()])) $current[] = $type->getId();
            }
            if ($current !== $before || count($after) !== count($before) || array_diff($after, $before) !== []
                || count(array_unique($after)) !== count($before)) return false;
            $next = 0;
            foreach ($types as $position => $type) {
                $target = isset($selected[$type->getId()]) ? $byId[$after[$next++]] : $type;
                $target->setDisplayPosition($position + 1);
            }
            return true;
        });
    }
}
