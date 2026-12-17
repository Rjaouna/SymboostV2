<?php

namespace App\Service;

use App\Entity\{Commande, Tournee, User, Zone};
use Doctrine\ORM\EntityManagerInterface;

final class TourneeOverview
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function awaitingClosure(): array
    {
        $rows = $this->manager->createQueryBuilder()
            ->select('t.id', 'z.nom AS zone', 'c.nom AS commercial')
            ->from(Tournee::class, 't')->leftJoin('t.zone', 'z')->leftJoin('t.commercial', 'c')
            ->where('t.completed = true')->andWhere("(t.status IS NULL OR t.status <> 'closed')")
            ->orderBy('t.id', 'DESC')->getQuery()->getArrayResult();
        $db = $this->manager->getConnection();
        $counts = [];
        if ($rows && $db->createSchemaManager()->tablesExist(['tournee_client_history'])) {
            foreach ($db->fetchAllAssociative('SELECT tournee_id, COUNT(*) AS cards, SUM(visited = 1) AS visited FROM tournee_client_history GROUP BY tournee_id') as $count) {
                $counts[$count['tournee_id']] = $count;
            }
        }
        foreach ($rows as &$row) {
            $row['cards'] = (int) ($counts[$row['id']]['cards'] ?? 0);
            $row['visited'] = (int) ($counts[$row['id']]['visited'] ?? 0);
        }
        return $rows;
    }

    public function metrics(): array
    {
        $db = $this->manager->getConnection();
        $row = $db->fetchAssociative("SELECT SUM(CASE WHEN completed = 0 THEN 1 ELSE 0 END) AS active, SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END) AS awaiting, COUNT(*) AS open, COUNT(DISTINCT commercial_id) AS commercials, (SELECT COALESCE(MAX(id),0) FROM tournee) AS highest FROM tournee WHERE status IS NULL OR status <> 'closed'");
        $row = array_map('intval', $row);
        $row['revision'] = hash('sha256', $row['highest'].'/'.$row['open'].'/'.$row['awaiting']);
        unset($row['highest']);
        $row['clients'] = (int) $db->fetchOne("SELECT COUNT(*) FROM user u JOIN tournee t ON t.id = u.tournee_id WHERE u.type = 'Revendeur' AND t.completed = 0 AND (t.status IS NULL OR t.status <> 'closed') AND (u.delivered = 0 OR u.delivered IS NULL)");
        $row['unbilled'] = (int) $db->fetchOne("SELECT COUNT(*) FROM commande o LEFT JOIN tournee t ON t.id = o.field_tour_id LEFT JOIN user u ON u.id = o.user_id LEFT JOIN tournee assigned ON assigned.id = u.tournee_id WHERE o.canal_vente = ? AND o.status <> 'annulee' AND (o.factured = 0 OR o.factured IS NULL) AND ((t.id IS NOT NULL AND (t.status IS NULL OR t.status <> 'closed')) OR (o.field_tour_id IS NULL AND assigned.id IS NOT NULL AND (assigned.status IS NULL OR assigned.status <> 'closed')))", [Commande::CANAL_TERRAIN]);
        $row['zones'] = (int) $db->fetchOne('SELECT COUNT(*) FROM zone');
        return $row;
    }

    public function tours(?int $commercialId = null): array
    {
        $query = $this->manager->createQueryBuilder()->select('t.id', 't.completed', 'z.id AS zoneId', 'z.nom AS zone', 'c.id AS commercialId', 'c.nom AS commercial', 'c.email AS ownerEmail', 'COUNT(DISTINCT u.id) AS clients')
            ->from(Tournee::class, 't')->join('t.zone', 'z')->join('t.commercial', 'c')
            ->leftJoin('t.clients', 'u', 'WITH', "u.type = 'Revendeur' AND (u.delivered = false OR u.delivered IS NULL)")
            ->where("t.status IS NULL OR t.status <> 'closed'")->groupBy('t.id, t.completed, z.id, z.nom, c.id, c.nom, c.email')->orderBy('t.completed', 'DESC')->addOrderBy('t.id', 'DESC');
        if ($commercialId !== null) $query->andWhere('c.id = :commercial')->setParameter('commercial', $commercialId);
        $rows = $query->getQuery()->getArrayResult();

        $emails = array_values(array_filter(array_column($rows, 'ownerEmail')));
        $accounts = [];
        if ($emails !== []) {
            foreach ($this->manager->createQueryBuilder()->select('u.id', 'u.email')->from(User::class, 'u')
                ->where('u.email IN (:emails)')->andWhere('u.type = :type')
                ->setParameter('emails', $emails)->setParameter('type', 'Commercial')->getQuery()->getArrayResult() as $account) {
                $accounts[mb_strtolower($account['email'])] = $account['id'];
            }
        }

        $historyByTour = [];
        $connection = $this->manager->getConnection();
        if ($connection->createSchemaManager()->tablesExist(['tournee_client_history'])) {
            foreach ($connection->fetchAllAssociative('SELECT tournee_id, COUNT(*) AS total_clients, SUM(visited = 1) AS visited_clients FROM tournee_client_history GROUP BY tournee_id') as $history) {
                $historyByTour[(int) $history['tournee_id']] = [
                    'total' => (int) $history['total_clients'],
                    'visited' => (int) $history['visited_clients'],
                ];
            }
        }

        foreach ($rows as &$row) {
            $row['commercialAccountId'] = $accounts[mb_strtolower($row['ownerEmail'] ?? '')] ?? null;
            $pending = (int) ($row['clients'] ?? 0);
            $history = $historyByTour[(int) $row['id']] ?? null;
            $row['clients'] = $pending;
            $row['visited'] = $history['visited'] ?? 0;
            $row['totalClients'] = $history['total'] ?? $pending;
        }
        unset($row);

        return $rows;
    }

    /** One row per reseller zone; counts never hydrate its reseller collection. */
    public function zones(): array
    {
        $rows = $this->manager->createQueryBuilder()->select('z.id', 'z.nom', 'z.codeZone AS code', 'z.description', 'COUNT(u.id) AS resellers')
            ->addSelect('SUM(CASE WHEN u.codeClient IS NOT NULL AND u.isVerified = true THEN 1 ELSE 0 END) AS eligible')
            ->from(Zone::class, 'z')->leftJoin('z.users', 'u', 'WITH', "u.type = 'Revendeur'")->groupBy('z.id, z.nom, z.codeZone, z.description')->orderBy('z.nom', 'ASC')->getQuery()->getArrayResult();
        $open = [];
        foreach ($this->tours() as $tour) $open[$tour['zoneId']] = $tour;
        $tourCounts = $this->manager->createQueryBuilder()
            ->select('IDENTITY(t.zone) AS zoneId, COUNT(t.id) AS tourCount')
            ->from(Tournee::class, 't')
            ->groupBy('zoneId')
            ->getQuery()
            ->getArrayResult();
        $history = [];
        foreach ($tourCounts as $tourCount) $history[$tourCount['zoneId']] = (int) $tourCount['tourCount'];
        foreach ($rows as &$row) {
            $row['resellers'] = (int) $row['resellers'];
            $row['eligible'] = (int) $row['eligible'];
            $row['tour'] = $open[$row['id']] ?? null;
            $row['tourCount'] = $history[$row['id']] ?? 0;
        }
        return $rows;
    }
}
