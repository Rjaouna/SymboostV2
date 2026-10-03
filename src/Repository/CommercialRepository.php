<?php

namespace App\Repository;

use App\Entity\Commercial;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commercial>
 */
class CommercialRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commercial::class);
    }

    /**
     * @return array<string, array{completed: int, active: int}>
     */
    public function getTourneeMetricsByEmail(): array
    {
        $rows = $this->createQueryBuilder('commercial')
            ->leftJoin('commercial.tournees', 'tournee')
            ->select('commercial.email AS email')
            ->addSelect('SUM(CASE WHEN tournee.completed = true THEN 1 ELSE 0 END) AS completedCount')
            ->addSelect('SUM(CASE WHEN tournee.completed = false THEN 1 ELSE 0 END) AS activeCount')
            ->groupBy('commercial.id, commercial.email')
            ->getQuery()
            ->getScalarResult();

        $metrics = [];

        foreach ($rows as $row) {
            $metrics[strtolower((string) $row['email'])] = [
                'completed' => (int) $row['completedCount'],
                'active' => (int) $row['activeCount'],
            ];
        }

        return $metrics;
    }

//    /**
//     * @return Commercial[] Returns an array of Commercial objects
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

//    public function findOneBySomeField($value): ?Commercial
//    {
//        return $this->createQueryBuilder('c')
//            ->andWhere('c.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
