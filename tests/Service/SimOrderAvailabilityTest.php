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
