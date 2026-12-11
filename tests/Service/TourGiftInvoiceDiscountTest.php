<?php

namespace App\Tests\Service;

use App\Entity\{Commande, Facture, SimType, User};
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class TourGiftInvoiceDiscountTest extends TestCase
{
    private function invoice(array $specs): Facture
    {
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $client = new User();
        $type = (new SimType())->setNom('SYMA 200 Go')->setPrix('9999');
        $orders = [];
        foreach ($specs as [$offered, $amount, $reference]) {
            $order = (new Commande())->setUser($client)->setTypeSim($type)->setQte(10)->setTotal($amount)->setFieldGift($offered);
            if ($reference !== null) $order->setFieldReferenceCents($reference);
            $orders[] = $order;
        }
        $invoice = (new Facture())->setClient($client);
        SurpriseGiftEnvironment::invoices($manager)->addSalesOrders($invoice, $orders);
        return $invoice;
    }

    public function testFullDiscountShowsFrozenValueWithoutChangingNetTotalsOrCreatingACreditNote(): void
    {
        $invoice = $this->invoice([[true, 0, 2500], [true, 0, 2500], [true, 0, 2500], [true, 0, 2500], [false, 25, 2500]]);
        self::assertCount(2, $invoice->getLigneFactures());
        $gift = $invoice->getLigneFactures()->first();
        self::assertSame(40, $gift->getQuantite());
        self::assertSame(10000, $gift->getOfferedDiscountHtCents());
        self::assertSame(100.0, $gift->getGrossMontantHT());
        self::assertSame(2.5, $gift->getDisplayUnitPriceHT());
        self::assertSame(0.0, $gift->getMontantTotalHT());
        self::assertSame(0.0, $gift->getPrixUnitaireHT());
        self::assertSame(125.0, $invoice->getGrossMontantHT());
        self::assertSame(25.0, $invoice->getMontantHT());
        self::assertSame(5.0, $invoice->getMontantTVA());
        self::assertSame(30.0, $invoice->getMontantTTC());
        self::assertCount(0, $invoice->getAvoirs());
    }

    public function testAnEntirelyOfferedInvoiceRemainsZero(): void
    {
        $invoice = $this->invoice([[true, 0, 2500]]);
        self::assertSame(25.0, $invoice->getGrossMontantHT());
        self::assertSame(2500, $invoice->getOfferedDiscountHtCents());
        self::assertSame(0.0, $invoice->getMontantHT());
        self::assertSame(0.0, $invoice->getMontantTVA());
        self::assertSame(0.0, $invoice->getMontantTTC());
    }

    public function testUnknownHistoricalValueIsNotRebuiltFromTheCurrentCatalogue(): void
    {
        $invoice = $this->invoice([[true, 0, null], [true, 0, 2500]]);
        self::assertCount(2, $invoice->getLigneFactures());
        self::assertSame(0, $invoice->getLigneFactures()->first()->getOfferedDiscountHtCents());
        self::assertSame(0.0, $invoice->getLigneFactures()->first()->getDisplayUnitPriceHT());
        self::assertSame(2500, $invoice->getOfferedDiscountHtCents());
    }

    public function testAnOrdinaryZeroPriceDoesNotBecomeAPromotionalDiscount(): void
    {
        $invoice = $this->invoice([[false, 0, 2500]]);
        self::assertSame(0, $invoice->getOfferedDiscountHtCents());
        self::assertSame(0.0, $invoice->getGrossMontantHT());
    }

    public function testAggregatedDiscountCanExceedTheSignedIntegerColumnLimit(): void
    {
        self::assertSame(4000000000, $this->invoice([[true, 0, 2000000000], [true, 0, 2000000000]])->getOfferedDiscountHtCents());
    }

    public function testAPaidOrderCannotBePresentedAsAFullyOfferedLine(): void
    {
        $this->expectException(\DomainException::class);
        $this->invoice([[true, 25, 2500]]);
    }
}
