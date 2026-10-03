<?php

namespace App\Repository;

use App\Entity\ChapeletCodeFormat;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ChapeletCodeFormat>
 */
class ChapeletCodeFormatRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChapeletCodeFormat::class);
    }

    /**
     * @return list<ChapeletCodeFormat>
     */
    public function findActiveFormats(): array
    {
        return $this->createQueryBuilder('format')
            ->andWhere('format.actif = :active')
            ->setParameter('active', true)
            ->orderBy('LENGTH(format.prefixe)', 'DESC')
            ->addOrderBy('format.prefixe', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function isPrefixUsed(string $prefixe): bool
    {
        $connection = $this->getEntityManager()->getConnection();
        $count = $connection->fetchOne(
            'SELECT COUNT(*) FROM chapelet WHERE code_chapelet LIKE :prefixe',
            ['prefixe' => strtoupper($prefixe) . '%'],
        );

        return (int) $count > 0;
    }
}
