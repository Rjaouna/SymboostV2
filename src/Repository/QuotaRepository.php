<?php

namespace App\Repository;

use App\Entity\Quota;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Quota>
 */
class QuotaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Quota::class);
    }

    /** @return list<Quota> */
    public function findInDisplayOrder(): array
    {
        $quotas = $this->findBy([], ['nom' => 'ASC']);
        usort($quotas, static fn (Quota $a, Quota $b): int => [$a->getDisplayOrder(), mb_strtolower($a->getNom()), $a->getId()]
            <=> [$b->getDisplayOrder(), mb_strtolower($b->getNom()), $b->getId()]);
        return $quotas;
    }

    //    /**
    //     * @return Quota[] Returns an array of Quota objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('q')
    //            ->andWhere('q.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('q.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Quota
    //    {
    //        return $this->createQueryBuilder('q')
    //            ->andWhere('q.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
