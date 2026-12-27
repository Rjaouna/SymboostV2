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
    /** Orders and their pricing snapshots for the channel and zone overview. */
    public function findForChannelOverview(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.user', 'u')->addSelect('u')
            ->leftJoin('u.codeZone', 'z')->addSelect('z')
            ->leftJoin('c.fieldTour', 't')->addSelect('t')
            ->leftJoin('t.zone', 'tz')->addSelect('tz')
            ->leftJoin('c.requestedItems', 'i')->addSelect('i')
            ->orderBy('c.id', 'DESC')->getQuery()->getResult();
    }

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }

    /** Open delivery groups, using two projections rather than a query per client. */
    public function findOpenDeliveryGroups(): array
    {
        $orders = $this->createQueryBuilder('c')
            ->select('c.id, c.numero, c.qte, c.status, c.simType, u.id AS userId, u.nomSociete, u.nomResponsable, u.codeClient, u.ville')
            ->addSelect('c.shippingAddressSnapshot AS shippingAddress')
            ->join('c.user', 'u')->where('c.status IN (:statuses)')->setParameter('statuses', ['en_attente', 'en_cours'])
            ->orderBy('c.createdAt', 'ASC')->addOrderBy('c.id', 'ASC')->getQuery()->getArrayResult();
        if ($orders === []) return [];
        $items = $this->getEntityManager()->createQueryBuilder()->select('IDENTITY(i.commande) AS orderId, COALESCE(i.typeName, t.nom) AS name')
            ->from(\App\Entity\CommandeItem::class, 'i')->join('i.simType', 't')->where('i.commande IN (:ids)')
            ->setParameter('ids', array_column($orders, 'id'))->orderBy('i.id', 'ASC')->getQuery()->getArrayResult();
        $names = [];
        foreach ($items as $item) $names[$item['orderId']][] = $item['name'];
        $groups = [];
        foreach ($orders as $order) {
            $id = $order['userId'];
            $groups[$id] ??= ['user' => ['id' => $id, 'nomSociete' => $order['nomSociete'], 'nomResponsable' => $order['nomResponsable'],
                'codeClient' => $order['codeClient'], 'ville' => $order['ville']], 'commandes' => [], 'cards' => 0, 'inProgress' => false];
            $order['details'] = isset($names[$order['id']]) ? implode(' + ', $names[$order['id']]) : ($order['simType'] ?: 'Cartes SIM');
            $groups[$id]['commandes'][] = $order;
            $groups[$id]['cards'] += $order['qte'];
            $groups[$id]['inProgress'] = $groups[$id]['inProgress'] || $order['status'] === 'en_cours';
        }
        return array_values($groups);
    }
    public function findCommandesByClientAndMonth($clientId, $startDate, $endDate)
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.user = :user')
            ->andWhere('c.createdAt BETWEEN :start AND :end')
            ->andWhere('c.factured = :factured')
            ->andWhere('c.canalVente IN (:canauxFacturables)')
            ->andWhere('c.status = :status')
            ->setParameter('user', $clientId)
            ->setParameter('start', $startDate)
            ->setParameter('end', $endDate)
            ->setParameter('factured', false) // Factured est un booléen, donc false pour 0
            ->setParameter('canauxFacturables', [Commande::CANAL_TERRAIN, Commande::CANAL_CLIENT])
            ->setParameter('status', 'validee')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array{search?: string, status?: string, zone?: int, canal?: string, billed?: string, commercial?: string, dateFrom?: \DateTimeImmutable, dateTo?: \DateTimeImmutable} $filters
     *
     * @return list<Commande>
     */
    public function findForOperations(array $filters, int $limit, int $offset): array
    {
        $queryBuilder = $this->createOperationsQueryBuilder($filters)
            ->orderBy('c.createdAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        $orders = $queryBuilder->getQuery()->getResult();
        if ($orders !== []) {
            // Fetch line items after pagination to avoid truncating orders on a collection join.
            $this->createQueryBuilder('orderWithItems')
                ->leftJoin('orderWithItems.requestedItems', 'item')->addSelect('item')
                ->andWhere('orderWithItems.id IN (:ids)')
                ->setParameter('ids', array_map(static fn (Commande $order): int => $order->getId(), $orders))
                ->getQuery()->getResult();
        }
        return $orders;
    }

    /**
     * @param array{search?: string, status?: string, zone?: int, canal?: string, billed?: string, commercial?: string, dateFrom?: \DateTimeImmutable, dateTo?: \DateTimeImmutable} $filters
     */
    public function countForOperations(array $filters): int
    {
        return (int) $this->createOperationsQueryBuilder($filters)
            ->select('COUNT(DISTINCT c.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param array{search?: string, status?: string, zone?: int, canal?: string, billed?: string, commercial?: string, dateFrom?: \DateTimeImmutable, dateTo?: \DateTimeImmutable} $filters
     *
     * @return array{total: int, totalAmount: float, orderedQuantity: int, validatedQuantity: int, pending: int}
     */
    public function getOperationsSummary(array $filters): array
    {
        $queryBuilder = $this->createOperationsQueryBuilder($filters)
            ->select('COUNT(DISTINCT c.id) AS total')
            ->addSelect("COALESCE(SUM(CASE WHEN c.status <> 'annulee' THEN c.total ELSE 0 END), 0) AS totalAmount")
            ->addSelect("COALESCE(SUM(CASE WHEN c.status <> 'annulee' THEN c.qte ELSE 0 END), 0) AS orderedQuantity")
            ->addSelect("COALESCE(SUM(CASE WHEN c.status <> 'annulee' THEN c.qtevalidee ELSE 0 END), 0) AS validatedQuantity")
            ->addSelect("SUM(CASE WHEN c.status IN ('en_attente', 'en_cours') THEN 1 ELSE 0 END) AS pending");

        $summary = $queryBuilder->getQuery()->getSingleResult();

        return [
            'total' => (int) $summary['total'],
            'totalAmount' => (float) $summary['totalAmount'],
            'orderedQuantity' => (int) $summary['orderedQuantity'],
            'validatedQuantity' => (int) $summary['validatedQuantity'],
            'pending' => (int) $summary['pending'],
        ];
    }

    /** @return list<string> */
    public function findDistinctSalesPeople(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('DISTINCT c.soldBy AS soldBy')
            ->andWhere('c.soldBy IS NOT NULL')
            ->andWhere('c.soldBy <> :empty')
            ->setParameter('empty', '')
            ->orderBy('c.soldBy', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(
            static fn (array $row): string => (string) $row['soldBy'],
            $rows,
        ));
    }

    /**
     * @param array{search?: string, status?: string, zone?: int, simType?: int, canal?: string, billed?: string, commercial?: string, dateFrom?: \DateTimeImmutable, dateTo?: \DateTimeImmutable} $filters
     */
    private function createOperationsQueryBuilder(array $filters): \Doctrine\ORM\QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('c')
            ->leftJoin('c.user', 'u')->addSelect('u')
            ->leftJoin('u.codeZone', 'z')->addSelect('z')
            ->leftJoin('c.fieldTour', 't')->addSelect('t')->leftJoin('t.zone', 'tz')->addSelect('tz')
            ->leftJoin('c.TypeSim', 'simType')->addSelect('simType');

        if ('' !== ($search = trim((string) ($filters['search'] ?? '')))) {
            $queryBuilder
                ->andWhere('LOWER(c.numero) LIKE :search OR LOWER(u.nomResponsable) LIKE :search OR LOWER(u.nomSociete) LIKE :search OR LOWER(u.codeClient) LIKE :search')
                ->setParameter('search', '%' . mb_strtolower($search) . '%');
        }

        if (null !== ($status = $filters['status'] ?? null)) {
            $queryBuilder->andWhere('c.status = :status')->setParameter('status', $status);
        }

        if (null !== ($zone = $filters['zone'] ?? null)) {
            $queryBuilder->andWhere('COALESCE(tz.id, z.id) = :zone')->setParameter('zone', $zone);
        }
        if ($filters['unknownZone'] ?? false) {
            $queryBuilder->andWhere('tz.id IS NULL AND z.id IS NULL');
        }
        if (($filters['channelGroup'] ?? null) === 'symboost') {
            $queryBuilder->andWhere('c.canalVente = :groupClient')->setParameter('groupClient', Commande::CANAL_CLIENT);
        } elseif (($filters['channelGroup'] ?? null) === 'local') {
            $queryBuilder->andWhere('c.canalVente IN (:groupLocal)')->setParameter('groupLocal', [Commande::CANAL_TERRAIN, Commande::CANAL_COMPTOIR]);
        } elseif (($filters['channelGroup'] ?? null) === 'unknown') {
            $queryBuilder->andWhere('c.canalVente NOT IN (:knownChannels) OR c.canalVente IS NULL')
                ->setParameter('knownChannels', [Commande::CANAL_CLIENT, Commande::CANAL_TERRAIN, Commande::CANAL_COMPTOIR]);
        }

        if (null !== ($type = $filters['simType'] ?? null)) {
            $queryBuilder->andWhere('simType.id = :simType OR EXISTS (SELECT item.id FROM App\Entity\CommandeItem item WHERE item.commande = c AND IDENTITY(item.simType) = :simType)')
                ->setParameter('simType', $type);
        }

        if (null !== ($canal = $filters['canal'] ?? null)) {
            $queryBuilder->andWhere('c.canalVente = :canal')->setParameter('canal', $canal);
        }

        if ('yes' === ($filters['billed'] ?? null)) {
            $queryBuilder->andWhere('c.factured = :billed')->setParameter('billed', true);
        } elseif ('no' === ($filters['billed'] ?? null)) {
            $queryBuilder->andWhere('(c.factured = :unbilled OR c.factured IS NULL)')->setParameter('unbilled', false);
        }

        if (null !== ($commercial = $filters['commercial'] ?? null)) {
            $queryBuilder->andWhere('c.soldBy = :commercial')->setParameter('commercial', $commercial);
        }

        if (null !== ($dateFrom = $filters['dateFrom'] ?? null)) {
            $queryBuilder->andWhere('c.createdAt >= :dateFrom')->setParameter('dateFrom', $dateFrom);
        }

        if (null !== ($dateTo = $filters['dateTo'] ?? null)) {
            $queryBuilder->andWhere('c.createdAt < :dateTo')->setParameter('dateTo', $dateTo->modify('+1 day'));
        }

        return $queryBuilder;
    }

    public function findTotalCommandeByClient($clientId, $startDate, $endDate)
    {
        return $this->createQueryBuilder('c')
            ->select('SUM(c.montantHt) as total')
            ->andWhere('c.user = :user')
            ->andWhere('c.status <> :cancelled')
            ->andWhere('c.createdAt BETWEEN :start AND :end')
            ->setParameter('user', $clientId)
            ->setParameter('cancelled', 'annulee')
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
    public function findOpenScanSummariesByClientCode(string $clientCode, array $orderIds = []): array
    {
        $query = $this->createQueryBuilder('c')
            ->select('c.id, u.nomResponsable AS user, c.code_client, c.simType AS typeCarte, c.numero, c.qte, c.qtevalidee, c.status, c.createdAt AS date')
            ->innerJoin('c.user', 'u')
            ->andWhere('c.code_client = :clientCode')
            ->andWhere('c.status IN (:statuses)')
            ->setParameter('clientCode', $clientCode)
            ->setParameter('statuses', ['en_cours', 'en_attente'])
            ->orderBy('c.createdAt', 'ASC');
        if ($orderIds !== []) $query->andWhere('c.id IN (:orderIds)')->setParameter('orderIds', $orderIds);
        $orders = $query->getQuery()->getArrayResult();
        if ($orders === []) { return []; }
        $items = $this->getEntityManager()->createQueryBuilder()->select('IDENTITY(i.commande) AS orderId, t.nom AS name, i.quantity, i.validatedQuantity AS validated')
            ->from(\App\Entity\CommandeItem::class, 'i')->join('i.simType', 't')->where('i.commande IN (:ids)')
            ->setParameter('ids', array_column($orders, 'id'))->orderBy('i.id', 'ASC')->getQuery()->getArrayResult();
        $byOrder = [];
        foreach ($items as $item) { $byOrder[$item['orderId']][] = $item; }
        foreach ($orders as &$order) { $order['items'] = $byOrder[$order['id']] ?? []; }
        return $orders;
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
