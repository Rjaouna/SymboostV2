<?php

namespace App\Tests\Service;

use App\Entity\{Limitation, SimType};
use App\Repository\LimitationRepository;
use App\Service\{SimPricing, TourPricing};
use PHPUnit\Framework\TestCase;

final class TourPricingTest extends TestCase
{
    /** @dataProvider boundaries */
    public function testCumulativeThresholdsAndCatalogueFallback(int $used, int $quantity, array $expected): void
    {
        $tiers = [(new Limitation())->setLimite(5)->setPrix(1), (new Limitation())->setLimite(10)->setPrix(2)];
        $repository = $this->createMock(LimitationRepository::class);
        $repository->method('findBy')->willReturn($tiers);
        $quote = (new TourPricing($repository, new SimPricing()))->quote((new SimType())->setNom('SFR')->setPrix('3,00')->setCardsPerBundle(10), $used, $quantity);
        self::assertSame($expected, $quote['unitPricesCents']);
        self::assertSame(array_sum($expected), $quote['totalCents']);
    }

    public static function boundaries(): iterable
    {
        yield [0, 5, [100, 100, 100, 100, 100]];
        yield [3, 5, [100, 100, 200, 200, 200]];
        yield [5, 5, [200, 200, 200, 200, 200]];
        yield [8, 5, [200, 200, 300, 300, 300]];
        yield [10, 5, [300, 300, 300, 300, 300]];
        yield [0, 10, [100, 100, 100, 100, 100, 200, 200, 200, 200, 200]];
    }

    public function testMalformedOrDuplicateLegacyTiersFailInsteadOfChoosingAnArbitraryPrice(): void
    {
        $repository = $this->createMock(LimitationRepository::class);
        $repository->method('findBy')->willReturn([(new Limitation())->setLimite(5)->setPrix(1), (new Limitation())->setLimite(5)->setPrix(2)]);
        $this->expectException(\DomainException::class);
        (new TourPricing($repository, new SimPricing()))->quote((new SimType())->setNom('SIM')->setPrix('3'), 10, 5);
    }

    public function testFractionsOfACentAreNotSilentlyBilled(): void
    {
        $repository = $this->createMock(LimitationRepository::class);
        $repository->method('findBy')->willReturn([(new Limitation())->setLimite(5)->setPrix(1.234)]);
        $this->expectException(\DomainException::class);
        (new TourPricing($repository, new SimPricing()))->quote((new SimType())->setNom('SIM')->setPrix('3'), 0, 5);
    }
}
