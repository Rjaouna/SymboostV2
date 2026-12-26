<?php

namespace App\Service;

use App\Entity\{Commande, Tournee, User};
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\EntityManagerInterface;

final class CommercialVisitCompletion
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly TourneeHistoryRecorder $history,
    ) {}

    /** Acquire before the client lock. Scanners never acquire this mutex. */
    public function lock(Tournee $tour): void
    {
        $db = $this->manager->getConnection();
        if (!$db->isTransactionActive()) throw new \LogicException('Visit completion requires a transaction.');
        $sql = $db->getDatabasePlatform() instanceof AbstractMySQLPlatform
            ? 'INSERT INTO tour_visit_lock (id) VALUES (?) ON DUPLICATE KEY UPDATE id = id'
            : 'INSERT INTO tour_visit_lock (id) VALUES (?) ON CONFLICT(id) DO UPDATE SET id = excluded.id';
        $db->executeStatement($sql, [$tour->getId()]);
    }

    /** Called under both the tour mutex and the client write lock. */
    public function complete(User $client, Tournee $tour, array $invoicedIds = []): bool
    {
        $this->manager->refresh($tour, LockMode::PESSIMISTIC_READ);
        if ($tour->getStatus() === 'closed' || ($client->getTournee() && $client->getTournee()->getId() !== $tour->getId())) {
            throw new \DomainException('L’affectation du client a changé. Actualisez la tournée.');
        }
        $query = $this->manager->createQueryBuilder()->select('COUNT(o.id)')->from(Commande::class, 'o')
            ->where('o.user = :client AND o.canalVente = :channel')
            ->andWhere('(o.fieldTour = :tour OR o.fieldTour IS NULL) AND (o.factured = false OR o.factured IS NULL) AND o.status <> :cancelled')
            ->setParameter('client', $client)->setParameter('tour', $tour)->setParameter('channel', Commande::CANAL_TERRAIN)->setParameter('cancelled', 'annulee');
        if ($invoicedIds) $query->andWhere('o.id NOT IN (:ids)')->setParameter('ids', $invoicedIds);
        // A scan arriving after the preview must remain visible and billable.
        if ((int) $query->getQuery()->getSingleScalarResult() > 0) return false;
        $pendingOrders = $this->manager->createQueryBuilder()->select('COUNT(o.id)')->from(Commande::class, 'o')
            ->where('o.user = :client AND o.canalVente = :channel AND o.gift = false AND o.status IN (:statuses)')
            ->setParameter('client', $client)->setParameter('channel', Commande::CANAL_CLIENT)
            ->setParameter('statuses', ['en_attente', 'en_cours'])->getQuery()->getSingleScalarResult();
        if ((int) $pendingOrders > 0) return false;

        $visitedAt = new \DateTimeImmutable();
        $client->setDelivered(true)->setLastVisite($visitedAt);
        $this->history->recordVisit($tour, $client, $visitedAt);
        $client->setTournee(null);
        $remaining = $this->manager->createQueryBuilder()->select('COUNT(u.id)')->from(User::class, 'u')
            ->where('u.tournee = :tour AND u.id != :client AND (u.delivered = false OR u.delivered IS NULL)')
            ->setParameter('tour', $tour)->setParameter('client', $client->getId())->getQuery()->getSingleScalarResult();
        $tour->setCompleted((int) $remaining === 0);
        return true;
    }

    public function finish(User $client, Tournee $tour): void
    {
        $this->manager->getConnection()->transactional(function () use ($client, $tour): void {
            $this->lock($tour);
            $this->manager->refresh($client, LockMode::PESSIMISTIC_WRITE);
            if ($client->getTournee()?->getId() !== $tour->getId()) throw new \DomainException('Ce client ne fait plus partie de cette tournée.');
            if (!$this->complete($client, $tour)) throw new \DomainException('Des ventes terrain restent à facturer. Validez-les avant de terminer la visite.');
            $this->manager->flush();
        });
    }
}
