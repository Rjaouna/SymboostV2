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
        if ($used >= 10) self::assertNull($quote['tariff']);
        else {
            self::assertSame(array_sum($expected), $quote['tariff']['totalCents']);
            self::assertSame($quantity, array_sum(array_column($quote['tariff']['tiers'], 'quantity')) + $quote['tariff']['catalogueQuantity']);
            self::assertSame($used + 1, $quote['tariff']['tiers'][0]['from']);
        }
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

    public function testTierIndicationDoesNotAssumeADiscountAndAllowsZero(): void
    {
        foreach ([0, 3, 4] as $price) {
            $repository = $this->createMock(LimitationRepository::class);
            $repository->method('findBy')->willReturn([(new Limitation())->setLimite(5)->setPrix($price)]);
            $quote = (new TourPricing($repository, new SimPricing()))->quote((new SimType())->setNom('SIM')->setPrix('3'), 0, 5);
            self::assertSame($price * 500, $quote['tariff']['totalCents']);
            self::assertSame($price * 100, $quote['tariff']['tiers'][0]['unitPriceCents']);
        }
    }
}
