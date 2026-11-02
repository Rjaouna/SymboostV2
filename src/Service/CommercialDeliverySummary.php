<?php

namespace App\Service;

use App\Entity\Commande;
use App\Entity\CommandeItem;
use App\Entity\SimType;
use App\Entity\Usage;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class CommercialDeliverySummary
{
    public function __construct(private EntityManagerInterface $manager) {}

    /** Bounded client pages share these queries; no query is issued per card. */
    public function forClients(array $clientIds, User $commercial): array
    {
        $clientIds = array_values(array_unique(array_map('intval', $clientIds)));
        if ($clientIds === []) return [];
        $summaries = [];
        $gift = $this->manager->createQueryBuilder()
            ->select('t.id', 't.nom AS label', 't.quotaSimOffertes AS quota')
            ->from(SimType::class, 't')->where('t.code = :code')->setParameter('code', 'carteoffert')
            ->orderBy('t.id', 'ASC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
        foreach ($clientIds as $id) {
            $quota = max(0, (int) ($gift['quota'] ?? 0)) * 5;
            $summaries[$id] = [
                'gift' => ['label' => $gift['label'] ?? 'Cartes SIM offertes', 'quota' => $quota, 'used' => 0, 'remaining' => $quota],
                'orders' => ['count' => 0, 'remaining' => 0, 'items' => []],
                'sales' => ['count' => 0, 'cards' => 0, 'total' => 0.0],
            ];
        }
        if ($gift) {
            $usages = $this->manager->createQueryBuilder()
                ->select('IDENTITY(u.user) AS client', 'SUM(u.consomation) AS used')
                ->from(Usage::class, 'u')->where('u.user IN (:clients)')->andWhere('u.type = :type')
                ->setParameter('clients', $clientIds)->setParameter('type', $gift['id'])
                ->groupBy('u.user')->getQuery()->getArrayResult();
            foreach ($usages as $usage) {
                $summary = &$summaries[$usage['client']]['gift'];
                $summary['used'] = max(0, (int) $usage['used']);
                $summary['remaining'] = max(0, $summary['quota'] - $summary['used']);
                unset($summary);
            }
        }
        $orders = $this->manager->createQueryBuilder()
            ->select('IDENTITY(o.user) AS client', 'o.simType AS label', 'o.gift', 'COUNT(o.id) AS orders',
                'SUM(o.qte) AS ordered', 'SUM(COALESCE(o.qtevalidee, 0)) AS validated')
            ->from(Commande::class, 'o')->where('o.user IN (:clients)')->andWhere('o.canalVente = :channel')
            ->andWhere('o.status IN (:statuses)')->andWhere('o.qte > COALESCE(o.qtevalidee, 0)')
            ->andWhere('o.requestedItems IS EMPTY')
            ->setParameter('clients', $clientIds)->setParameter('channel', Commande::CANAL_CLIENT)
            ->setParameter('statuses', ['en_attente', 'en_cours'])
            ->groupBy('o.user', 'o.simType', 'o.gift')->orderBy('o.simType', 'ASC')->getQuery()->getArrayResult();
        foreach ($orders as $row) {
            $remaining = (int) $row['ordered'] - (int) $row['validated'];
            $summary = &$summaries[$row['client']]['orders'];
            $summary['count'] += (int) $row['orders'];
            $summary['remaining'] += $remaining;
            $summary['items'][] = ['label' => $row['label'], 'gift' => (bool) $row['gift'],
                'ordered' => (int) $row['ordered'], 'validated' => (int) $row['validated'], 'remaining' => $remaining];
            unset($summary);
        }
        $groupedCounts = $this->manager->createQueryBuilder()
            ->select('IDENTITY(o.user) AS client', 'COUNT(o.id) AS orders')
            ->from(Commande::class, 'o')->where('o.user IN (:clients)')->andWhere('o.canalVente = :channel')
            ->andWhere('o.status IN (:statuses)')->andWhere('o.qte > COALESCE(o.qtevalidee, 0)')
            ->andWhere('o.requestedItems IS NOT EMPTY')
            ->setParameter('clients', $clientIds)->setParameter('channel', Commande::CANAL_CLIENT)
            ->setParameter('statuses', ['en_attente', 'en_cours'])->groupBy('o.user')->getQuery()->getArrayResult();
        foreach ($groupedCounts as $row) { $summaries[$row['client']]['orders']['count'] += (int) $row['orders']; }
        $items = $this->manager->createQueryBuilder()
            ->select('IDENTITY(o.user) AS client', 't.nom AS label', 'o.gift', 'SUM(i.quantity) AS ordered', 'SUM(i.validatedQuantity) AS validated')
            ->from(CommandeItem::class, 'i')->join('i.commande', 'o')->join('i.simType', 't')
            ->where('o.user IN (:clients)')->andWhere('o.canalVente = :channel')->andWhere('o.status IN (:statuses)')
            ->andWhere('i.quantity > i.validatedQuantity')
            ->setParameter('clients', $clientIds)->setParameter('channel', Commande::CANAL_CLIENT)
            ->setParameter('statuses', ['en_attente', 'en_cours'])
            ->groupBy('o.user', 't.id', 't.nom', 'o.gift')->orderBy('t.nom', 'ASC')->getQuery()->getArrayResult();
        foreach ($items as $row) {
            $remaining = (int) $row['ordered'] - (int) $row['validated'];
            $summaries[$row['client']]['orders']['remaining'] += $remaining;
            $summaries[$row['client']]['orders']['items'][] = ['label' => $row['label'], 'gift' => (bool) $row['gift'],
                'ordered' => (int) $row['ordered'], 'validated' => (int) $row['validated'], 'remaining' => $remaining];
        }
        $sales = $this->manager->createQueryBuilder()
            ->select('IDENTITY(o.user) AS client', 'COUNT(o.id) AS scans', 'SUM(o.qtevalidee) AS cards', 'SUM(o.total) AS total')
            ->from(Commande::class, 'o')->where('o.user IN (:clients)')->andWhere('o.canalVente = :channel')
            ->andWhere('o.soldBy = :seller')->andWhere('o.factured = false')
            ->setParameter('clients', $clientIds)->setParameter('channel', Commande::CANAL_TERRAIN)
            ->setParameter('seller', $commercial->getNomResponsable())->groupBy('o.user')->getQuery()->getArrayResult();
        foreach ($sales as $row) {
            $summaries[$row['client']]['sales'] = ['count' => (int) $row['scans'], 'cards' => (int) $row['cards'], 'total' => (float) $row['total']];
        }
        return $summaries;
    }

    public function forClient(User $client, User $commercial): array
    {
        return $this->forClients([$client->getId()], $commercial)[$client->getId()];
    }
}
