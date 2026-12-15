<?php

namespace App\Service;

use App\Entity\{Commande, Commercial, Tournee, User, Zone};
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\EntityManagerInterface;

final class TourneeLifecycle
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly CommercialVisitCompletion $visits,
        private readonly TourneeOverview $overview,
        private readonly TourneeHistoryRecorder $history,
        private readonly FieldSaleCancellation $fieldSales,
    ) {}

    private function lock(): void
    {
        $db = $this->manager->getConnection();
        $sql = $db->getDatabasePlatform() instanceof AbstractMySQLPlatform
            ? 'INSERT INTO tour_planning_lock (id) VALUES (1) ON DUPLICATE KEY UPDATE id = id'
            : 'INSERT INTO tour_planning_lock (id) VALUES (1) ON CONFLICT(id) DO UPDATE SET id = excluded.id';
        $db->executeStatement($sql);
    }

    private function transaction(callable $work): mixed
    {
        try { return $this->manager->getConnection()->transactional($work); }
        catch (\Throwable $error) { $this->manager->clear(); throw $error; }
    }

    /** Reviewable suggestions: keep the previous seller, balance new zones by reseller count. */
    public function plan(): array
    {
        $zones = array_values(array_filter($this->overview->zones(), static fn ($z) => $z['eligible'] > 0));
        $sellers = $this->manager->getRepository(Commercial::class)->findBy(['isCommercial' => true], ['nom' => 'ASC', 'id' => 'ASC']);
        $loads = array_fill_keys(array_map(static fn ($c) => $c->getId(), $sellers), 0);
        $latest = [];
        foreach ($this->manager->createQueryBuilder()->select('IDENTITY(t.zone) AS zone', 'IDENTITY(t.commercial) AS seller')->from(Tournee::class, 't')->orderBy('t.id', 'DESC')->getQuery()->getArrayResult() as $tour) $latest[$tour['zone']] ??= $tour['seller'];
        foreach ($zones as &$zone) {
            $seller = $latest[$zone['id']] ?? null;
            if (!isset($loads[$seller])) { asort($loads, SORT_NUMERIC); $seller = array_key_first($loads); }
            $zone['seller'] = $seller;
            if ($seller !== null) $loads[$seller] += $zone['eligible'];
        }
        $metrics = $this->overview->metrics();
        return ['zones' => $zones, 'sellers' => $sellers, 'open' => $metrics['open'], 'revision' => $metrics['revision']];
    }

    public function generate(array $assignments, array $counts, ?string $expectedScope = null): int
    {
        return $this->transaction(function () use ($assignments, $counts, $expectedScope): int {
            $this->lock();
            $metrics = $this->overview->metrics();
            if ($metrics['open'] > 0) throw new \DomainException('Terminez et clôturez toutes les tournées avant de générer un nouveau cycle.');
            $this->assertScope($expectedScope, $metrics['revision']);
            $plan = $this->plan();
            if (!$plan['zones']) throw new \DomainException('Aucune zone ne contient de revendeur activé à desservir.');
            $expected = array_map(static fn ($z) => (string) $z['id'], $plan['zones']); $provided = array_map('strval', array_keys($assignments)); sort($expected); sort($provided);
            if ($provided !== $expected) throw new \DomainException('Les zones ont changé. Actualisez le récapitulatif avant de générer les tournées.');
            $createdTours = [];
            foreach ($plan['zones'] as $row) {
                if (!is_scalar($counts[$row['id']] ?? null) || (string) $counts[$row['id']] !== (string) $row['eligible']) throw new \DomainException('Le nombre de revendeurs a changé. Vérifiez à nouveau le récapitulatif.');
                $id = $assignments[$row['id']];
                $seller = is_scalar($id) && ctype_digit((string) $id) ? $this->manager->find(Commercial::class, (int) $id) : null;
                if (!$seller) throw new \DomainException('Choisissez un commercial disponible pour chaque tournée.');
                $tour = (new Tournee())->setZone($this->manager->find(Zone::class, $row['id']))->setCommercial($seller);
                $this->createLocked($tour);
                $createdTours[] = $tour;
            }
            $this->manager->flush();
            foreach ($createdTours as $tour) $this->history->recordAssignments($tour, $tour->getClients());
            $this->manager->flush();
            return count($createdTours);
        });
    }

    public function create(Tournee $tour): void
    {
        $this->transaction(function () use ($tour): void {
            $this->lock();
            $this->createLocked($tour);
            $this->manager->flush();
            $this->history->recordAssignments($tour, $tour->getClients());
            $this->manager->flush();
        });
    }

    private function createLocked(Tournee $tour): void
    {
        $zone = $tour->getZone(); $seller = $tour->getCommercial();
        if (!$zone || !$seller) throw new \DomainException('Choisissez une zone et un commercial.');
        $this->manager->refresh($zone, LockMode::PESSIMISTIC_WRITE); $this->manager->refresh($seller, LockMode::PESSIMISTIC_READ);
        if (!$seller->isCommercial()) throw new \DomainException('Ce commercial n’est plus disponible.');
        $open = (int) $this->manager->createQueryBuilder()->select('COUNT(t.id)')->from(Tournee::class, 't')->where("t.zone = :zone AND (t.status IS NULL OR t.status <> 'closed')")->setParameter('zone', $zone)->getQuery()->getSingleScalarResult();
        if ($open > 0) throw new \DomainException('Cette zone possède déjà une tournée ouverte. Clôturez-la avant de recommencer.');
        $clients = $this->manager->createQueryBuilder()->select('u')->from(User::class, 'u')->where("u.codeZone = :zone AND u.type = 'Revendeur' AND u.codeClient IS NOT NULL AND u.isVerified = true")->setParameter('zone', $zone)->orderBy('u.id')->getQuery()->getResult();
        if (!$clients) throw new \DomainException('Cette zone ne contient aucun revendeur activé.');
        foreach ($clients as $client) {
            $this->manager->refresh($client, LockMode::PESSIMISTIC_WRITE);
            if ($client->getCodeZone()?->getId() !== $zone->getId()) throw new \DomainException('Le rattachement des revendeurs a changé. Actualisez la zone.');
            if ($client->getTournee() && $client->getTournee()->getStatus() !== 'closed') throw new \DomainException('Un revendeur de cette zone appartient déjà à une tournée ouverte.');
            $tour->addClient($client); $client->setDelivered(false);
        }
        $tour->setCompleted(false)->setStatus('pending')->setStartedAt(new \DateTimeImmutable()); $zone->setStatut('encours')->setLanced(true);
        $this->manager->persist($tour);
    }

    /** Cancelling a tour also cancels unbilled sales for clients who were not visited. */
    public function close(?Tournee $single = null, bool $cancel = false, ?string $expectedScope = null, ?User $actor = null): array
    {
        return $this->transaction(function () use ($single, $cancel, $expectedScope, $actor): array {
            $this->lock();
            if ($single === null) $this->assertScope($expectedScope, $this->overview->metrics()['revision']);
            $query = $this->manager->createQueryBuilder()->select('t')->from(Tournee::class, 't')->where("t.status IS NULL OR t.status <> 'closed'")->orderBy('t.id');
            if ($single) $query->andWhere('t.id = :id')->setParameter('id', $single->getId());
            elseif (!$cancel) $query->andWhere('t.completed = true');
            $tours = $query->getQuery()->getResult();
            $result = ['closed' => 0, 'cancelled' => 0, 'released' => 0, 'salesCancelled' => 0];
            foreach ($tours as $tour) {
                $this->visits->lock($tour);
                $clients = $this->manager->createQueryBuilder()->select('u')->from(User::class, 'u')->where('u.tournee = :tour')->setParameter('tour', $tour)->orderBy('u.id')->getQuery()->getResult();
                foreach ($clients as $client) $this->manager->refresh($client, LockMode::PESSIMISTIC_WRITE);
                $this->manager->refresh($tour, LockMode::PESSIMISTIC_WRITE);
                if ($tour->getStatus() === 'closed') continue;
                $remaining = array_filter($clients, static fn ($u) => !$u->isDelivered());
                if (!$cancel && (!$tour->isCompleted() || $remaining)) throw new \DomainException('Terminez toutes les visites avant de clôturer cette tournée.');
                if ($cancel && $remaining) {
                    foreach ($remaining as $client) $result['salesCancelled'] += $this->fieldSales->cancelRemainingTourSales($tour, $client, $actor);
                }
                $unbilled = $this->manager->createQueryBuilder()->select('o.id')->from(Commande::class, 'o')->leftJoin('o.user', 'owner')
                    ->where('o.canalVente = :channel AND (o.factured = false OR o.factured IS NULL) AND o.status <> :cancelled')->andWhere('(o.fieldTour = :tour OR (o.fieldTour IS NULL AND owner.tournee = :tour))')
                    ->setParameter('channel', Commande::CANAL_TERRAIN)->setParameter('tour', $tour)->setParameter('cancelled', 'annulee')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getScalarResult();
                if ($unbilled) throw new \DomainException('Des ventes terrain de visites déjà réalisées ou à traiter restent non facturées sur la tournée #'.$tour->getId().'. Aucune tournée n’a été modifiée.');
                foreach ($clients as $client) { if (!$client->isDelivered()) ++$result['released']; $client->setTournee(null); }
                $cancelled = !$tour->isCompleted();
                $tour->setStatus('closed')->setClosedAt(new \DateTimeImmutable());
                ++$result[$cancelled ? 'cancelled' : 'closed'];
                $zone = $tour->getZone(); $this->manager->refresh($zone, LockMode::PESSIMISTIC_WRITE);
                // Persist this closure before testing for another historical open tour of the same zone.
                $this->manager->flush();
                $other = (int) $this->manager->createQueryBuilder()->select('COUNT(t.id)')->from(Tournee::class, 't')->where("t.zone = :zone AND (t.status IS NULL OR t.status <> 'closed')")->setParameter('zone', $zone)->getQuery()->getSingleScalarResult();
                if (!$other) $zone->setStatut(null)->setLanced(false);
            }
            $this->manager->flush();
            return $result;
        });
    }

    private function assertScope(?string $expected, string $current): void
    {
        if ($expected !== null && !hash_equals($current, $expected)) throw new \DomainException('Les tournées ont évolué depuis l’ouverture de ce formulaire. Actualisez la liste et vérifiez le nouveau cycle avant de confirmer. Aucune tournée n’a été modifiée.');
    }
}
