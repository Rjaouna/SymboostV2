<?php

namespace App\Tests\Service;

use App\Entity\CarteSim;
use App\Entity\Chapelet;
use App\Entity\PendingSimCards;
use App\Entity\SimType;
use App\Repository\CarteSimRepository;
use App\Repository\PendingSimCardsRepository;
use App\Service\SimCardPublicationService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class SimCardPublicationServiceTest extends TestCase
{
    public function testItPublishesPendingCardsInOneTransaction(): void
    {
        $pendingCard = $this->pendingCard('7605477757916750464');
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('commit');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->expects(self::once())->method('persist')->with(self::isInstanceOf(CarteSim::class));
        $entityManager->expects(self::once())->method('flush');

        $pendingRepository = $this->createMock(PendingSimCardsRepository::class);
        $pendingRepository->expects(self::once())->method('findUnmigratedCardsForPublication')->willReturn([$pendingCard]);
        $productionRepository = $this->createMock(CarteSimRepository::class);
        $productionRepository
            ->expects(self::once())
            ->method('findBySerialNumbers')
            ->with(['7605477757916750464'])
            ->willReturn([]);

        $result = (new SimCardPublicationService($entityManager, $pendingRepository, $productionRepository))->publish();

        self::assertSame(1, $result->publishedCards);
        self::assertSame(0, $result->reconciledCards);
        self::assertTrue($pendingCard->isMigrated());
    }

    public function testItReconcilesAnAlreadyPublishedCardWithTheSameSource(): void
    {
        $pendingCard = $this->pendingCard('9580366492936032221');
        $productionCard = (new CarteSim())
            ->setSerialNumber('9580366492936032221')
            ->setType($pendingCard->getType())
            ->setChapelet($pendingCard->getChapelet())
            ->setReserved(false);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('commit');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::once())->method('flush');

        $pendingRepository = $this->createMock(PendingSimCardsRepository::class);
        $pendingRepository->method('findUnmigratedCardsForPublication')->willReturn([$pendingCard]);
        $productionRepository = $this->createMock(CarteSimRepository::class);
        $productionRepository->method('findBySerialNumbers')->willReturn([$productionCard]);

        $result = (new SimCardPublicationService($entityManager, $pendingRepository, $productionRepository))->publish();

        self::assertSame(0, $result->publishedCards);
        self::assertSame(1, $result->reconciledCards);
        self::assertTrue($pendingCard->isMigrated());
    }

    public function testItRollsBackWhenAnExistingSerialHasADifferentSource(): void
    {
        $pendingCard = $this->pendingCard('4433589253013132162');
        $anotherType = (new SimType())->setNom('Carte Sim 10')->setCode('cartesim10')->setPrix('5.00');
        $this->setEntityId($pendingCard->getType(), 1);
        $this->setEntityId($anotherType, 2);
        $productionCard = (new CarteSim())
            ->setSerialNumber('4433589253013132162')
            ->setType($anotherType)
            ->setChapelet($pendingCard->getChapelet())
            ->setReserved(false);
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('rollBack');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $pendingRepository = $this->createMock(PendingSimCardsRepository::class);
        $pendingRepository->method('findUnmigratedCardsForPublication')->willReturn([$pendingCard]);
        $productionRepository = $this->createMock(CarteSimRepository::class);
        $productionRepository->method('findBySerialNumbers')->willReturn([$productionCard]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('existe déjà en production avec un type ou un chapelet différent');

        (new SimCardPublicationService($entityManager, $pendingRepository, $productionRepository))->publish();
    }

    private function pendingCard(string $serialNumber): PendingSimCards
    {
        $simType = (new SimType())->setNom('Carte Sim 5')->setCode('cartesim05')->setPrix('3.00');
        $chapelet = (new Chapelet())->setCodeChapelet('SBL12345678901')->setTypeCartes($simType)->setReserved(false);

        return (new PendingSimCards())
            ->setSerialNumber($serialNumber)
            ->setType($simType)
            ->setChapelet($chapelet)
            ->setImportedCsv(true)
            ->setMigrated(false);
    }

    private function setEntityId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
