<?php

namespace App\Repository;

use App\Entity\SimType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SimType>
 */
class SimTypeRepository extends ServiceEntityRepository
{
    /** @return list<SimType> */
    public function findInDisplayOrder(): array
    {
        return $this->findBy([], ['displayPosition' => 'ASC', 'nom' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<SimType> */
    public function findCatalogWithQuotas(): array
    {
        return $this->createQueryBuilder('t')->addSelect('l', 'q')->leftJoin('t.quotaLimits', 'l')->leftJoin('l.quota', 'q')->orderBy('t.displayPosition', 'ASC')->addOrderBy('t.nom', 'ASC')->addOrderBy('t.id', 'ASC')->getQuery()->getResult();
    }
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SimType::class);
    }

    //    /**
    //     * @return SimType[] Returns an array of SimType objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('s')
    //            ->andWhere('s.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('s.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?SimType
    //    {
    //        return $this->createQueryBuilder('s')
    //            ->andWhere('s.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
