<?php

namespace App\Tests\Service;

use App\Entity\Quota;
use App\Entity\SimType;
use App\Entity\User;
use App\Service\SimOrderAvailability;
use PHPUnit\Framework\TestCase;

class SimOrderAvailabilityTest extends TestCase
{
    /**
     * @dataProvider simTypeCodeProvider
     */
    public function testItRecognizesCanonicalAndLegacySimTypeCodes(string $name, string $code, ?int $expected): void
    {
        $simType = (new SimType())->setNom($name)->setCode($code)->setPrix('10');

        self::assertSame($expected, (new SimOrderAvailability())->getDenomination($simType));
    }

    public function testItCalculatesTheRemainingQuotaForTheActualType(): void
    {
        $quota = (new Quota())
            ->setNom('Premium')
            ->setCode('premium')
            ->setSim5Quota('40')
            ->setSim10Quota('40')
            ->setSim15Quota('40')
            ->setSim20Quota('40');
        $user = (new User())
            ->setQuotas($quota)
            ->setSim20Usage(7);
        $simType = (new SimType())
            ->setNom('im 20')
            ->setCode('sim20')
            ->setPrix('10');
        $simType->setQuotaLimit($quota, 40);
        $user->usageFor($simType, true)->setUsed(7);

        self::assertSame(33, (new SimOrderAvailability())->getRemainingChapelets($user, $simType));
    }

    /** @dataProvider priceAndQuotaProvider */
    public function testPriceAndQuotaDetermineOrderAvailability(string $price, ?int $limit, int $used, bool $giftOnly, string $reason, int $remaining): void
    {
        $quota = (new Quota())->setNom('Revendeur');
        $user = (new User())->setQuotas($quota);
        $type = (new SimType())->setNom('Carte gratuite')->setPrix($price)->setGiftOnly($giftOnly);
        if ($limit !== null) $type->setQuotaLimit($quota, $limit);
        $user->usageFor($type, true)->setUsed($used);

        $option = (new SimOrderAvailability())->option($user, $type);

        self::assertSame($reason, $option['reason']);
        self::assertSame($remaining, $option['remaining']);
        self::assertSame(0, $option['baseUnitPriceCents']);
        self::assertSame(0, $option['unitPriceCents']);
    }

    public static function priceAndQuotaProvider(): iterable
    {
        yield 'free decimal price' => ['0.00', 2, 0, false, '', 2];
        yield 'free comma price with usage' => ['0,00', 2, 1, false, '', 1];
        yield 'free integer price' => ['0', 2, 0, false, '', 2];
        yield 'free without quota' => ['0.00', null, 0, false, 'Quota non attribué pour ce type', 0];
        yield 'free with zero quota' => ['0.00', 0, 0, false, 'Type non autorisé pour votre quota', 0];
        yield 'free with exhausted quota' => ['0.00', 2, 2, false, 'Quota épuisé', 0];
        yield 'gift only' => ['0.00', 2, 0, true, 'Réservé aux cadeaux', 0];
        yield 'missing price' => ['', 2, 0, false, 'Tarif à configurer', 0];
        yield 'invalid price' => ['invalide', 2, 0, false, 'Tarif à configurer', 0];
        yield 'negative price' => ['-1.00', 2, 0, false, 'Tarif à configurer', 0];
    }

    public static function simTypeCodeProvider(): iterable
    {
        yield 'canonical 5' => ['Carte SIM 5', 'cartesim05', 5];
        yield 'canonical 10' => ['Carte SIM 10', 'cartesim10', 10];
        yield 'legacy 20' => ['im 20', 'sim20', 20];
        yield 'legacy typo 20' => ['carte sim 0', 'cartesime20', 20];
        yield 'offered cards' => ['Cartes offerts', 'carteoffert', null];
        yield 'unsupported' => ['Carte spéciale', 'speciale', null];
    }
}
