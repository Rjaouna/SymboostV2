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
     * @return array<string, array{completed: int, active: int, total: int, tours: list<array{id: int, zone: string}>}>
     */
    public function getTourneeMetricsByEmail(): array
    {
        $rows = $this->createQueryBuilder('commercial')
            ->leftJoin('commercial.tournees', 'tournee')
            ->select('commercial.email AS email')
            ->addSelect('SUM(CASE WHEN tournee.completed = true THEN 1 ELSE 0 END) AS completedCount')
            ->addSelect("SUM(CASE WHEN tournee.completed = false AND (tournee.status IS NULL OR tournee.status <> 'closed') THEN 1 ELSE 0 END) AS activeCount")
            ->addSelect('COUNT(tournee.id) AS totalCount')
            ->groupBy('commercial.id, commercial.email')
            ->getQuery()
            ->getScalarResult();

        $metrics = [];

        foreach ($rows as $row) {
            $email = strtolower(trim((string) $row['email']));
            $metrics[$email] ??= ['completed' => 0, 'active' => 0, 'total' => 0, 'tours' => []];
            $metrics[$email]['completed'] += (int) $row['completedCount'];
            $metrics[$email]['active'] += (int) $row['activeCount'];
            $metrics[$email]['total'] += (int) $row['totalCount'];
        }

        $activeTours = $this->createQueryBuilder('commercial')
            ->innerJoin('commercial.tournees', 'tournee')
            ->innerJoin('tournee.zone', 'zone')
            ->select('commercial.email AS email, tournee.id AS id, zone.nom AS zoneName')
            ->andWhere('tournee.completed = false')
            ->andWhere("tournee.status IS NULL OR tournee.status <> 'closed'")
            ->orderBy('tournee.id', 'DESC')
            ->getQuery()
            ->getScalarResult();

        foreach ($activeTours as $tour) {
            $email = strtolower(trim((string) $tour['email']));
            $metrics[$email]['tours'][] = ['id' => (int) $tour['id'], 'zone' => $tour['zoneName']];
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
