<?php

namespace App\Repository;

use App\Entity\Chapelet;
use App\Entity\SimType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Chapelet>
 */
class ChapeletRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Chapelet::class);
    }

    /**
     * @return list<Chapelet>
     */
    public function findStockByPrefix(string $prefix, ?SimType $simType = null): array
    {
        $queryBuilder = $this->createQueryBuilder('chapelet')
            ->leftJoin('chapelet.typeCartes', 'type')
            ->addSelect('type')
            ->andWhere('chapelet.codeChapelet LIKE :prefix')
            ->setParameter('prefix', $prefix . '%');

        if (null !== $simType) {
            $queryBuilder->andWhere('chapelet.typeCartes = :type')->setParameter('type', $simType);
        }

        return $queryBuilder
            ->orderBy('chapelet.updatedAt', 'DESC')
            ->addOrderBy('chapelet.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    //    /**
    //     * @return Chapelet[] Returns an array of Chapelet objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('c.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Chapelet
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
