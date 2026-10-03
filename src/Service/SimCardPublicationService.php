<?php

namespace App\Service;

use App\Entity\CarteSim;
use App\Entity\PendingSimCards;
use App\Repository\CarteSimRepository;
use App\Repository\PendingSimCardsRepository;
use Doctrine\ORM\EntityManagerInterface;

final class SimCardPublicationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PendingSimCardsRepository $pendingSimCardsRepository,
        private readonly CarteSimRepository $carteSimRepository,
    ) {
    }

    public function publish(): SimCardPublicationResult
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $pendingCards = $this->pendingSimCardsRepository->findUnmigratedCardsForPublication();
            $serialNumbers = array_map(
                static fn (PendingSimCards $card): string => (string) $card->getSerialNumber(),
                $pendingCards,
            );
            $productionCards = $this->indexBySerial($this->carteSimRepository->findBySerialNumbers($serialNumbers));
            $publishedCards = 0;
            $reconciledCards = 0;

            foreach ($pendingCards as $pendingCard) {
                $serialNumber = $pendingCard->getSerialNumber();

                if ($serialNumber === null || $pendingCard->getType() === null || $pendingCard->getChapelet() === null) {
                    throw new \LogicException('Une carte de préproduction est incomplète et ne peut pas être publiée.');
                }

                $existingProductionCard = $productionCards[$serialNumber] ?? null;
                if ($existingProductionCard !== null) {
                    $this->assertSameSource($pendingCard, $existingProductionCard);
                    $pendingCard->setMigrated(true);
                    ++$reconciledCards;
                    continue;
                }

                $productionCard = (new CarteSim())
                    ->setSerialNumber($serialNumber)
                    ->setChapelet($pendingCard->getChapelet())
                    ->setType($pendingCard->getType())
                    ->setReserved(false);

                $this->entityManager->persist($productionCard);
                $pendingCard->setMigrated(true);
                ++$publishedCards;
            }

            $this->entityManager->flush();
            $connection->commit();

            return new SimCardPublicationResult($publishedCards, $reconciledCards);
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }

    /** @param list<CarteSim> $cards @return array<string, CarteSim> */
    private function indexBySerial(array $cards): array
    {
        $indexedCards = [];

        foreach ($cards as $card) {
            $serialNumber = $card->getSerialNumber();
            if ($serialNumber !== null) {
                $indexedCards[$serialNumber] = $card;
            }
        }

        return $indexedCards;
    }

    private function assertSameSource(PendingSimCards $pendingCard, CarteSim $productionCard): void
    {
        if (
            $productionCard->getType()?->getId() !== $pendingCard->getType()?->getId()
            || $productionCard->getChapelet()?->getId() !== $pendingCard->getChapelet()?->getId()
        ) {
            throw new \LogicException(sprintf(
                'Le numéro de série %s existe déjà en production avec un type ou un chapelet différent.',
                $pendingCard->getSerialNumber(),
            ));
        }
    }
}
