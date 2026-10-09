<?php

namespace App\Tests\Entity;

use App\Entity\Commande;
use PHPUnit\Framework\TestCase;

final class CommandeSalesChannelTest extends TestCase
{
    public function testCounterSaleIsTheSafeDefaultAndFieldSaleIsExplicit(): void
    {
        $commande = new Commande();

        self::assertSame(Commande::CANAL_COMPTOIR, $commande->getCanalVente());
        self::assertFalse($commande->isVenteTerrain());

        $commande->setCanalVente(Commande::CANAL_TERRAIN);

        self::assertTrue($commande->isVenteTerrain());
        self::assertTrue($commande->isFacturable());

        $commande->setCanalVente(Commande::CANAL_CLIENT);

        self::assertTrue($commande->isFacturable());

        $commande->setCanalVente(Commande::CANAL_COMPTOIR);

        self::assertFalse($commande->isFacturable());
    }

    public function testAnUnknownSalesChannelIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Commande())->setCanalVente('autre');
    }
}
