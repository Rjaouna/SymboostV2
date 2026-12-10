<?php

namespace App\Service;

use App\Entity\Commande;
use App\Entity\CommandeItem;
use App\Entity\SimType;
use App\Entity\Tournee;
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
        $gifts = $this->manager->createQueryBuilder()
            ->select('t.id', 't.nom AS label', 't.quotaSimOffertes AS quota', 't.cardsPerBundle AS cardsPerBundle')
            ->from(SimType::class, 't')->where('t.quotaSimOffertes > 0')
            ->orderBy('t.id', 'ASC')->getQuery()->getArrayResult();
        foreach ($clientIds as $id) {
            $items = [];
            foreach ($gifts as $gift) {
                $size = (int) $gift['cardsPerBundle'];
                $quota = (int) $gift['quota'] * $size;
                $items[(int) $gift['id']] = ['label' => $gift['label'], 'cardsPerBundle' => $size, 'quota' => $quota,
                    'used' => 0, 'remaining' => $quota, 'remainingChapelets' => (int) $gift['quota']];
            }
            $summaries[$id] = [
                'gift' => ['label' => count($gifts) === 1 ? $gifts[0]['label'] : 'Cartes SIM offertes',
                    'cardsPerBundle' => count($gifts) === 1 ? (int) $gifts[0]['cardsPerBundle'] : 0,
                    'quota' => 0, 'used' => 0, 'remaining' => 0, 'remainingChapelets' => 0, 'items' => $items],
                'orders' => ['count' => 0, 'remaining' => 0, 'items' => []],
                'sales' => ['count' => 0, 'cards' => 0, 'total' => 0.0],
            ];
        }
        if ($gifts !== []) {
            $usages = $this->manager->createQueryBuilder()
                ->select('IDENTITY(o.user) AS client', 'IDENTITY(o.TypeSim) AS type', 'COUNT(o.id) AS scans')
                ->from(Commande::class, 'o')->join('o.user', 'u')->join('o.fieldTour', 'tour')->join('tour.commercial', 'seller')
                ->where('o.user IN (:clients) AND o.TypeSim IN (:types) AND o.canalVente = :channel')
                ->andWhere('(u.tournee = tour OR (u.tournee IS NULL AND u.delivered = true AND tour.zone = u.codeZone AND seller.email = :email AND tour.status != :closed'
                    .' AND tour.id = (SELECT MAX(recent.id) FROM '.Tournee::class.' recent JOIN recent.commercial recentSeller WHERE recent.zone = u.codeZone AND recentSeller.email = :email AND recent.status != :closed)))')
                ->setParameter('clients', $clientIds)->setParameter('types', array_column($gifts, 'id'))->setParameter('channel', Commande::CANAL_TERRAIN)
                ->setParameter('email', $commercial->getUserIdentifier())->setParameter('closed', 'closed')
                ->groupBy('o.user', 'o.TypeSim')->getQuery()->getArrayResult();
            foreach ($usages as $usage) {
                $summary = &$summaries[$usage['client']]['gift']['items'][(int) $usage['type']];
                $summary['used'] = min($summary['quota'], max(0, (int) $usage['scans']) * $summary['cardsPerBundle']);
                $summary['remaining'] = max(0, $summary['quota'] - $summary['used']);
                $summary['remainingChapelets'] = intdiv($summary['remaining'], $summary['cardsPerBundle']);
                unset($summary);
            }
        }
        foreach ($summaries as &$recap) {
            foreach (['quota', 'used', 'remaining', 'remainingChapelets'] as $key) $recap['gift'][$key] = array_sum(array_column($recap['gift']['items'], $key));
        }
        unset($recap);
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
        $salesQuery = $this->manager->createQueryBuilder()
            ->select('IDENTITY(o.user) AS client', 'COUNT(o.id) AS scans', 'SUM(o.qtevalidee) AS cards', 'SUM(o.total) AS total')
            ->from(Commande::class, 'o')->where('o.user IN (:clients)')->andWhere('o.canalVente = :channel')
            ->andWhere('o.factured = false')
            ->setParameter('clients', $clientIds)->setParameter('channel', Commande::CANAL_TERRAIN)
            ->groupBy('o.user');
        $sales = FieldSaleOwnership::apply($salesQuery, $commercial)->getQuery()->getArrayResult();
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
