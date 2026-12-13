<?php

namespace App\Service;

use App\Entity\{CarteSim, Chapelet, Commande, LignesCommande, User};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** Shared stock boundary for counter and commercial sales; all writes commit together. */
final class BundleReservation
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function run(User $client, Chapelet $bundle, callable $operation): mixed
    {
        return $this->manager->wrapInTransaction(function () use ($client, $bundle, $operation): mixed {
            $this->manager->refresh($client, LockMode::PESSIMISTIC_WRITE);
            $type = $bundle->getTypeCartes();
            if ($type === null) throw new \DomainException('Le type du chapelet est manquant.');
            $this->manager->refresh($type, LockMode::PESSIMISTIC_READ);
            $this->manager->refresh($bundle, LockMode::PESSIMISTIC_WRITE);
            if ($bundle->isReserved()) throw new \DomainException('Le chapelet est déjà réservé.');
            if ($bundle->getTypeCartes()?->getId() !== $type->getId()) throw new \DomainException('Le type du chapelet a changé. Rouvrez la livraison.');
            $cards = $this->manager->createQueryBuilder()->select('c')->from(CarteSim::class, 'c')
                ->where('c.chapelet = :bundle')->setParameter('bundle', $bundle)->orderBy('c.id', 'ASC')
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
            if (count($cards) !== $bundle->getCardsPerBundle()) throw new \DomainException(sprintf('Le chapelet doit contenir exactement %d cartes SIM.', $bundle->getCardsPerBundle()));
            foreach ($cards as $card) {
                $this->manager->refresh($card);
                if ($card->isReserved() || $card->getPurchasedBy() !== null || $card->getType()?->getId() !== $type->getId()) {
                    throw new \DomainException('Une carte de ce chapelet est déjà attribuée ou de type incorrect.');
                }
            }
            $this->releaseCancelledLineLinks($cards);
            return $operation($cards);
        });
    }

    /** Older cancelled sales retained their one-to-one card link; release it before the card is sold again. */
    private function releaseCancelledLineLinks(array $cards): void
    {
        $cardIds = array_values(array_filter(array_map(static fn (CarteSim $card): ?int => $card->getId(), $cards)));
        if ($cardIds === []) return;

        $lines = $this->manager->createQueryBuilder()->select('line')->from(LignesCommande::class, 'line')
            ->join('line.commande', 'o')
            ->where('IDENTITY(line.cartesSims) IN (:cardIds)')
            ->andWhere('o.canalVente = :channel AND o.status = :cancelled AND o.fieldCancelledAt IS NOT NULL')
            ->setParameter('cardIds', $cardIds)
            ->setParameter('channel', Commande::CANAL_TERRAIN)
            ->setParameter('cancelled', 'annulee')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        if ($lines === []) return;
        foreach ($lines as $line) $line->setCartesSims(null);
        // Flush the old unique links before inserting the new sale lines, within the same transaction.
        $this->manager->flush();
    }
}
