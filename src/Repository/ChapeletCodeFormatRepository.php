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

    /** @param list<ChapeletCodeFormat> $formats @return array<int, string> */
    public function deletionReasonsFor(array $formats): array
    {
        $ids = array_values(array_filter(array_map(static fn (ChapeletCodeFormat $format): ?int => $format->getId(), $formats)));
        if ($ids === []) return [];
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT f.id, CASE WHEN EXISTS (SELECT 1 FROM sim_type t WHERE t.chapelet_code_format_id = f.id) THEN 1 ELSE 0 END AS linked
            FROM chapelet_code_format f WHERE f.id IN (?) AND (
                EXISTS (SELECT 1 FROM sim_type t WHERE t.chapelet_code_format_id = f.id)
                OR EXISTS (SELECT 1 FROM chapelet c WHERE SUBSTRING(c.code_chapelet, 1, LENGTH(f.prefixe)) = f.prefixe))",
            [$ids], [\Doctrine\DBAL\ArrayParameterType::INTEGER],
        );
        $reasons = [];
        foreach ($rows as $row) $reasons[(int) $row['id']] = $row['linked'] ? 'Ce format est lié à un type de carte. Désactivez-le plutôt que de le supprimer.' : 'Ce format a déjà été utilisé pour des chapelets. Désactivez-le plutôt que de le supprimer.';
        return $reasons;
    }

    public function deletionReason(ChapeletCodeFormat $format): ?string
    {
        return $this->deletionReasonsFor([$format])[$format->getId()] ?? null;
    }
}
