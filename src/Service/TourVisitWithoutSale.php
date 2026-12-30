<?php

namespace App\Service;

use App\Entity\{Commande, Tournee, User};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class TourVisitWithoutSale
{
    public const REASONS = [
        'stock' => 'Stock suffisant',
        'concurrent' => 'Fidélité concurrente',
        'demande' => 'Pas de demande',
        'absent' => 'Décideur absent',
        'churn' => 'Churn élevé (mise au point)',
        'autre' => 'Autre',
    ];

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly CommercialVisitCompletion $visits,
        private readonly TourneeHistoryRecorder $history,
    ) {}

    public function finish(Tournee $tour, int $clientId, string $reason, ?string $comment): void
    {
        $comment = trim($comment ?? '');
        if (!isset(self::REASONS[$reason]) || mb_strlen($comment) > 1000 || ($reason === 'autre' && $comment === '')) {
            throw new \DomainException('Choisissez un motif valide et précisez « Autre » si nécessaire.');
        }
        try {
            $this->manager->getConnection()->transactional(function () use ($tour, $clientId, $reason, $comment): void {
                $this->visits->lock($tour);
                $this->manager->refresh($tour, LockMode::PESSIMISTIC_WRITE);
                $client = $this->manager->find(User::class, $clientId);
                if (!$client) throw new \DomainException('Client introuvable.');
                $this->manager->refresh($client, LockMode::PESSIMISTIC_WRITE);
                if ($tour->getStatus() === 'closed' || $tour->isCompleted() || $client->getType() !== 'Revendeur'
                    || $client->getTournee()?->getId() !== $tour->getId() || $client->isDelivered()) {
                    throw new \DomainException('Ce client ne fait plus partie des visites à traiter.');
                }
                $pending = (int) $this->manager->createQueryBuilder()->select('COUNT(o.id)')->from(Commande::class, 'o')
                    ->where('o.user = :client AND o.status <> :cancelled')
                    ->andWhere('((o.canalVente = :field AND (o.factured = false OR o.factured IS NULL OR o.fieldTour = :tour)) OR (o.canalVente = :online AND (o.status IN (:pending) OR (o.status = :validated AND (o.factured = false OR o.factured IS NULL)))))')
                    ->setParameter('client', $client)->setParameter('cancelled', 'annulee')
                    ->setParameter('tour', $tour)
                    ->setParameter('field', Commande::CANAL_TERRAIN)->setParameter('online', Commande::CANAL_CLIENT)
                    ->setParameter('pending', ['en_attente', 'en_cours'])->setParameter('validated', 'validee')->getQuery()->getSingleScalarResult();
                if ($pending) throw new \DomainException('Ce client a une commande ou une vente terrain à traiter. Terminez ce parcours avant de déclarer une visite sans vente.');
                $now = new \DateTimeImmutable();
                $this->history->recordVisit($tour, $client, $now, $reason, $comment !== '' ? $comment : null);
                // This was an attempted visit; an absent decision-maker is never recorded as a delivery.
                if ($reason !== 'absent') $client->setLastVisite($now);
                $client->setDelivered(false)->setTournee(null);
                $this->manager->flush();
                $remaining = (int) $this->manager->createQueryBuilder()->select('COUNT(u.id)')->from(User::class, 'u')
                    ->where('u.tournee = :tour AND (u.delivered = false OR u.delivered IS NULL)')
                    ->setParameter('tour', $tour)->getQuery()->getSingleScalarResult();
                $tour->setCompleted($remaining === 0);
                $this->manager->flush();
            });
        } catch (\Throwable $error) {
            $this->manager->clear();
            throw $error;
        }
    }
}
