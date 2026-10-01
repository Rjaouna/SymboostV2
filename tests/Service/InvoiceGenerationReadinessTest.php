<?php

namespace App\Tests\Service;

use App\Entity\SimType;
use App\Repository\SimTypeRepository;
use App\Service\InvoiceGenerationReadiness;
use PHPUnit\Framework\TestCase;

class InvoiceGenerationReadinessTest extends TestCase
{
    public function testItReportsOnlyTheMissingSimTypes(): void
    {
        $repository = $this->createMock(SimTypeRepository::class);
        $repository
            ->expects(self::once())
            ->method('findBy')
            ->with(['code' => ['cartesim05', 'cartesim10', 'cartesim15', 'cartesim20']])
            ->willReturn([
                $this->simType('Carte SIM 10', 'cartesim10'),
                $this->simType('Carte SIM 15', 'cartesim15'),
                $this->simType('Carte SIM 20', 'cartesim20'),
            ]);

        $readiness = new InvoiceGenerationReadiness($repository);
        $missing = $readiness->getMissingSimTypes();

        self::assertSame(['cartesim05' => 'Carte SIM 5'], $missing);
        self::assertSame(
            'Créez d’abord les types de cartes manquants : Carte SIM 5 (cartesim05).',
            $readiness->getUnavailableReason($missing)
        );
    }

    public function testItIsReadyWhenEveryRequiredSimTypeExists(): void
    {
        $repository = $this->createMock(SimTypeRepository::class);
        $repository->method('findBy')->willReturn([
            $this->simType('Carte SIM 5', 'cartesim05'),
            $this->simType('Carte SIM 10', 'cartesim10'),
            $this->simType('Carte SIM 15', 'cartesim15'),
            $this->simType('Carte SIM 20', 'cartesim20'),
        ]);

        $readiness = new InvoiceGenerationReadiness($repository);

        self::assertTrue($readiness->isReady());
    }

    private function simType(string $name, string $code): SimType
    {
        return (new SimType())
            ->setNom($name)
            ->setCode($code)
            ->setPrix('0.00');
    }
}
