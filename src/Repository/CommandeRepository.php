<?php

namespace App\Repository;

use App\Entity\Commande;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commande>
 */
class CommandeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }
    public function findCommandesByClientAndMonth($clientId, $startDate, $endDate)
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.user = :user')
            ->andWhere('c.createdAt BETWEEN :start AND :end')
            ->andWhere('c.factured = :factured')
            ->setParameter('user', $clientId)
            ->setParameter('start', $startDate)
            ->setParameter('end', $endDate)
            ->setParameter('factured', false) // Factured est un booléen, donc false pour 0
            ->getQuery()
            ->getResult();
    }

    public function findTotalCommandeByClient($clientId, $startDate, $endDate)
    {
        return $this->createQueryBuilder('c')
            ->select('SUM(c.montantHt) as total')
            ->andWhere('c.user = :user')
            ->andWhere('c.createdAt BETWEEN :start AND :end')
            ->setParameter('user', $clientId)
            ->setParameter('start', $startDate)
            ->setParameter('end', $endDate)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<array{status: string, count: string}> */
    public function countByStatus(): array
    {
        return $this->createQueryBuilder('c')
            ->select('c.status AS status, COUNT(c.id) AS count')
            ->groupBy('c.status')
            ->getQuery()
            ->getArrayResult();
    }

    public function countCreatedSince(\DateTimeInterface $date): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.createdAt >= :date')
            ->setParameter('date', $date)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Returns only the data required by the chapelet scanning station.
     *
     * @return list<array{id: int, user: string, code_client: string, typeCarte: string, numero: string, qte: int, qtevalidee: int|null, status: string, date: string}>
     */
    public function findOpenScanSummariesByClientCode(string $clientCode): array
    {
        return $this->createQueryBuilder('c')
            ->select('c.id, u.nomResponsable AS user, c.code_client, t.nom AS typeCarte, c.numero, c.qte, c.qtevalidee, c.status, c.createdAt AS date')
            ->innerJoin('c.user', 'u')
            ->innerJoin('c.TypeSim', 't')
            ->andWhere('c.code_client = :clientCode')
            ->andWhere('c.status IN (:statuses)')
            ->setParameter('clientCode', $clientCode)
            ->setParameter('statuses', ['en_cours', 'en_attente'])
            ->orderBy('c.createdAt', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }


    //    /**
    //     * @return Commande[] Returns an array of Commande objects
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

    //    public function findOneBySomeField($value): ?Commande
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
