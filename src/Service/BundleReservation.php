<?php

namespace App\Service;

use App\Entity\{CarteSim, Chapelet, User};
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
            return $operation($cards);
        });
    }
}
