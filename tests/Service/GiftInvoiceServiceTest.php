<?php

namespace App\Tests\Service;

use App\Entity\Commande;
use App\Entity\User;
use App\Repository\FactureRepository;
use App\Repository\SymaBusinessConfigRepository;
use App\Service\InvoiceGenerationReadiness;
use App\Service\InvoiceNumberingService;
use App\Service\InvoiceService;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class GiftInvoiceServiceTest extends TestCase
{
    public function testGiftInvoiceAndCreditNoteCancelExactlyAndUseExistingNumbering(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE invoice_number_sequence (document_type TEXT NOT NULL, invoice_date TEXT NOT NULL, counter_value INTEGER NOT NULL, PRIMARY KEY(document_type, invoice_date))');
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly(2))->method('persist');
        $entityManager->expects(self::never())->method('flush');
        $numbering = new InvoiceNumberingService($connection, $this->createMock(SymaBusinessConfigRepository::class));
        $service = new InvoiceService($entityManager, $this->createMock(InvoiceGenerationReadiness::class), $this->createMock(FactureRepository::class), $numbering);
        $order = (new Commande())->setNumero('CDE_000042')->setGift(true)->setUser(new User())->setQte(5)->setSimType('Carte Sim 5')->setMontantHt(12.35)->setTotal('14.82');

        $documents = $service->createGiftDocuments($order, new \DateTimeImmutable('2026-10-14 12:00:00+00:00'));
        $invoice = $documents['invoice'];
        $credit = $documents['creditNote'];

        self::assertSame('FAC', $invoice->getType());
        self::assertSame('AVV', $credit->getType());
        self::assertNotSame($invoice->getNumeroFacture(), $credit->getNumeroFacture());
        self::assertTrue($invoice->isGift());
        self::assertTrue($credit->isGift());
        self::assertSame($invoice, $credit->getFactureOrigine());
        self::assertSame(0.0, $invoice->getMontantRestantTtc());
        self::assertTrue($invoice->isSoldeeParAvoir());
        self::assertEqualsWithDelta(0, $invoice->getMontantHT() + $credit->getMontantHT(), .00001);
        self::assertEqualsWithDelta(0, $invoice->getMontantTVA() + $credit->getMontantTVA(), .00001);
        self::assertEqualsWithDelta(0, $invoice->getMontantTTC() + $credit->getMontantTTC(), .00001);
        self::assertSame(5, $invoice->getLigneFactures()->first()->getQuantite());
        self::assertTrue($order->isFactured());
        $order->onPrePersist();
        self::assertTrue($order->isFactured());
        $regularOrder = (new Commande())->setFactured(true);
        $regularOrder->onPrePersist();
        self::assertFalse($regularOrder->isFactured());
        $connection->close();
    }
}
