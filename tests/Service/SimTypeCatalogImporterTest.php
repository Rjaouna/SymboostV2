<?php

namespace App\Tests\Service;

use App\Entity\SimType;
use App\Repository\SimTypeRepository;
use App\Service\SimTypeCatalog;
use App\Service\SimTypeCatalogImporter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class SimTypeCatalogImporterTest extends TestCase
{
    public function testItCreatesOnlyMissingTypesWithoutChangingExistingOnes(): void
    {
        $existing = (new SimType())
            ->setNom('Tarif personnalisé')
            ->setCode('cartesim10')
            ->setPrix('99.00');
        $legacy = (new SimType())
            ->setNom('Ancien type 20')
            ->setCode('sim20')
            ->setPrix('10.00');

        $repository = $this->createMock(SimTypeRepository::class);
        $repository->expects(self::once())->method('findAll')->willReturn([$existing, $legacy]);

        $persisted = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects(self::exactly(4))
            ->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$persisted): void {
                $persisted[] = $entity;
            });
        $entityManager->expects(self::once())->method('flush');

        $result = (new SimTypeCatalogImporter($repository, $entityManager))->importMissing();

        self::assertSame(1, $result['preserved']);
        self::assertSame(
            ['Carte Sim 5', 'Carte Sim 15', 'Carte Sim 20', 'Cartes offerts'],
            $result['created']
        );
        self::assertSame(
            ['cartesim05', 'cartesim15', 'cartesim20', 'carteoffert'],
            array_map(static fn (SimType $simType): ?string => $simType->getCode(), $persisted)
        );
        self::assertSame('Tarif personnalisé', $existing->getNom());
        self::assertSame('99.00', $existing->getPrix());
        self::assertSame('Ancien type 20', $legacy->getNom());
        self::assertSame('10.00', $legacy->getPrix());
    }

    public function testASecondImportDoesNotCreateDuplicates(): void
    {
        $existingTypes = [];

        foreach (SimTypeCatalog::all() as $code => $definition) {
            $existingTypes[] = (new SimType())
                ->setNom($definition['nom'])
                ->setCode($code)
                ->setPrix($definition['prix']);
        }

        $repository = $this->createMock(SimTypeRepository::class);
        $repository->expects(self::once())->method('findAll')->willReturn($existingTypes);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::never())->method('flush');

        $result = (new SimTypeCatalogImporter($repository, $entityManager))->importMissing();

        self::assertSame([], $result['created']);
        self::assertSame(5, $result['preserved']);
    }
}
