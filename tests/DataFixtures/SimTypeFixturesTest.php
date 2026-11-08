<?php

namespace App\Tests\DataFixtures;

use App\DataFixtures\SimTypeFixtures;
use App\Entity\SimType;
use Doctrine\Persistence\ObjectManager;
use PHPUnit\Framework\TestCase;

class SimTypeFixturesTest extends TestCase
{
    public function testFixtureCreatesTheExpectedSimTypesAndPreservesTheirDates(): void
    {
        $persisted = [];
        $manager = $this->createMock(ObjectManager::class);
        $quotaRepository = $this->createMock(\Doctrine\Persistence\ObjectRepository::class);
        $quotaRepository->method('findAll')->willReturn([]);
        $manager->method('getRepository')->willReturn($quotaRepository);
        $manager
            ->expects(self::exactly(5))
            ->method('persist')
            ->willReturnCallback(static function (object $object) use (&$persisted): void {
                $persisted[] = $object;
            });
        $manager->expects(self::once())->method('flush');

        (new SimTypeFixtures())->load($manager);

        self::assertCount(5, $persisted);
        self::assertContainsOnlyInstancesOf(SimType::class, $persisted);

        $simTypesByCode = [];
        foreach ($persisted as $simType) {
            $simTypesByCode[$simType->getCode()] = $simType;
        }

        $expected = [
            'cartesim05' => ['Carte Sim 5', '3.00', '2024-12-28 18:29:49', '2025-09-05 16:54:00'],
            'cartesim10' => ['Carte Sim 10', '5.00', '2024-12-28 18:30:03', '2025-09-05 16:54:18'],
            'cartesim15' => ['Carte Sim 15', '7.00', '2024-12-28 18:30:17', '2025-09-05 16:54:36'],
            'cartesim20' => ['Carte Sim 20', '12.00', '2024-12-28 18:30:32', '2025-09-05 16:54:45'],
            'carteoffert' => ['Cartes offerts', '0.00', '2024-12-28 18:30:45', '2025-04-14 17:56:54'],
        ];

        foreach ($expected as $code => [$nom, $prix, $createdAt, $updatedAt]) {
            self::assertArrayHasKey($code, $simTypesByCode);

            $simType = $simTypesByCode[$code];
            $originalCreatedAt = $simType->getCreatedAt();
            $originalUpdatedAt = $simType->getUpdatedAt();

            $simType->onPrePersist();

            self::assertSame($nom, $simType->getNom());
            self::assertSame($prix, $simType->getPrix());
            self::assertSame($createdAt, $simType->getCreatedAt()?->format('Y-m-d H:i:s'));
            self::assertSame($updatedAt, $simType->getUpdatedAt()?->format('Y-m-d H:i:s'));
            self::assertSame($originalCreatedAt, $simType->getCreatedAt());
            self::assertSame($originalUpdatedAt, $simType->getUpdatedAt());
        }
    }
}
