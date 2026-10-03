<?php

namespace App\Tests\Service;

use App\Entity\SimType;
use App\Entity\User;
use App\Repository\SimTypeRepository;
use App\Service\BonusRedemptionService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class BonusRedemptionServiceTest extends TestCase
{
    public function testItRejectsAnEmptySelectionBeforeStartingATransaction(): void
    {
        $service = new BonusRedemptionService(
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(SimTypeRepository::class),
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Sélectionnez au moins un chapelet');

        $service->redeem(new User(), []);
    }

    public function testItRecalculatesTheCostAndUpdatesTheLegacyBonusCounters(): void
    {
        $user = (new User())->setTotalBonus('50.00')->setSim5Usage(2)->setSim5Bonus(0);
        $this->setEntityId($user, 7);

        $simType = (new SimType())
            ->setNom('Carte Sim 5')
            ->setCode('cartesim05')
            ->setPrix('3.00');
        $this->setEntityId($simType, 12);

        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('commit');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager
            ->expects(self::once())
            ->method('find')
            ->willReturn($user);
        $entityManager->expects(self::once())->method('flush');

        $repository = $this->createMock(SimTypeRepository::class);
        $repository
            ->expects(self::once())
            ->method('find')
            ->with(12)
            ->willReturn($simType);

        $result = (new BonusRedemptionService($entityManager, $repository))->redeem($user, [
            ['typeId' => 12, 'quantity' => 1],
        ]);

        self::assertSame(['balanceCents' => 3500, 'redeemedBundles' => 1], $result);
        self::assertSame('35.00', $user->getTotalBonus());
        self::assertSame(1, $user->getSim5Usage());
        self::assertSame(1, $user->getSim5Bonus());
    }

    private function setEntityId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
