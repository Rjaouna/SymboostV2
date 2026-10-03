<?php

namespace App\Repository;

use App\Entity\CarteSim;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarteSim>
 */
class CarteSimRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CarteSim::class);
    }
    public function countByType(): array
    {
        return $this->createQueryBuilder('c')
            ->select('t.nom AS typeName, t.code AS typeCode, COUNT(c.id) AS count')
            ->leftJoin('c.type', 't') // Utilisation de LEFT JOIN pour inclure les types même sans cartes réservées
            ->where('c.reserved = 0 OR c.reserved IS NULL') // Vérifier les cartes réservées à 0 ou non réservées
            ->groupBy('t.id, t.nom, t.code')
            ->orderBy('t.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns the complete production stock, including cards already reserved or sold.
     *
     * @return list<array{typeId: int, typeName: string, typeCode: string, chapeletCode: ?string, chapeletReserved: bool|null, cardCount: string, reservedCount: string}>
     */
    public function summarizeByTypeAndChapelet(): array
    {
        return $this->createQueryBuilder('c')
            ->select('t.id AS typeId, t.nom AS typeName, t.code AS typeCode, ch.codeChapelet AS chapeletCode, ch.reserved AS chapeletReserved, COUNT(c.id) AS cardCount, SUM(CASE WHEN c.reserved = true THEN 1 ELSE 0 END) AS reservedCount')
            ->leftJoin('c.type', 't')
            ->leftJoin('c.chapelet', 'ch')
            ->groupBy('t.id, t.nom, t.code, ch.codeChapelet, ch.reserved')
            ->orderBy('t.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<CarteSim> */
    public function findByTypeAndChapeletPrefix(object $simType, string $prefix): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.chapelet', 'ch')
            ->addSelect('ch')
            ->andWhere('c.type = :type')
            ->andWhere('ch.codeChapelet LIKE :prefix')
            ->setParameter('type', $simType)
            ->setParameter('prefix', $prefix . '%')
            ->orderBy('c.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<string> $serialNumbers
     * @return list<CarteSim>
     */
    public function findBySerialNumbers(array $serialNumbers): array
    {
        if ($serialNumbers === []) {
            return [];
        }

        return $this->createQueryBuilder('card')
            ->leftJoin('card.type', 'type')
            ->addSelect('type')
            ->leftJoin('card.chapelet', 'chapelet')
            ->addSelect('chapelet')
            ->andWhere('card.serialNumber IN (:serialNumbers)')
            ->setParameter('serialNumbers', $serialNumbers)
            ->getQuery()
            ->getResult();
    }



//    /**
//     * @return CarteSim[] Returns an array of CarteSim objects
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

//    public function findOneBySomeField($value): ?CarteSim
//    {
//        return $this->createQueryBuilder('c')
//            ->andWhere('c.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
