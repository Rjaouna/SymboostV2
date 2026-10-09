<?php

namespace App\Tests\Entity;

use App\Entity\Facture;
use PHPUnit\Framework\TestCase;

final class FactureCreditNoteTest extends TestCase
{
    public function testIssuedNumberCannotBeChanged(): void
    {
        $facture = (new Facture())->setNumeroFacture('SB-07102026-001');

        $this->expectException(\LogicException::class);
        $facture->setNumeroFacture('SB-07102026-002');
    }

    public function testCreditNoteCanFullySettleAnInvoice(): void
    {
        $invoice = (new Facture())
            ->setType('FAC')
            ->setMontantTTC(30.0);
        $creditNote = (new Facture())
            ->setType('AVV')
            ->setMontantTTC(-30.0);

        $invoice->addAvoir($creditNote);

        self::assertSame($invoice, $creditNote->getFactureOrigine());
        self::assertSame(-30.0, $invoice->getMontantAvoirsTtc());
        self::assertSame(0.0, $invoice->getMontantRestantTtc());
        self::assertTrue($invoice->isSoldeeParAvoir());
    }

    public function testCreditNoteCanPartiallySettleAnInvoice(): void
    {
        $invoice = (new Facture())
            ->setType('FAC')
            ->setMontantTTC(72.0);
        $creditNote = (new Facture())
            ->setType('AVV')
            ->setMontantTTC(-30.0);

        $invoice->addAvoir($creditNote);

        self::assertSame(42.0, $invoice->getMontantRestantTtc());
        self::assertFalse($invoice->isSoldeeParAvoir());
    }
}
