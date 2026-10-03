<?php

namespace App\Repository;

use App\Entity\CarteSim;
use App\Entity\PendingSimCards;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PendingSimCards>
 */
class PendingSimCardsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PendingSimCards::class);
    }

    public function hasUnpublishedCards(): bool
    {
        $count = $this->createQueryBuilder('pending')
            ->select('COUNT(pending.id)')
            ->leftJoin(CarteSim::class, 'production', 'WITH', 'production.serialNumber = pending.serialNumber')
            ->andWhere('pending.migrated = :migrated')
            ->andWhere('production.id IS NULL')
            ->setParameter('migrated', false)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    /** @return list<PendingSimCards> */
    public function findUnmigratedCardsForPublication(): array
    {
        return $this->createQueryBuilder('pending')
            ->leftJoin('pending.type', 'type')
            ->addSelect('type')
            ->leftJoin('pending.chapelet', 'chapelet')
            ->addSelect('chapelet')
            ->andWhere('pending.migrated = :migrated')
            ->setParameter('migrated', false)
            ->orderBy('pending.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    //    /**
    //     * @return PendingSimCards[] Returns an array of PendingSimCards objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('p.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?PendingSimCards
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
