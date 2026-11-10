<?php

namespace App\Service;

/** Compatibility entry point: all invoice creation follows the same transactional workflow. */
class FactureGenerator
{
    public function __construct(private readonly InvoiceService $invoices) {}

    public function genererFactures(): array
    {
        $count = $this->invoices->generateSalesInvoicesForMonth(new \DateTimeImmutable());
        return ['success' => sprintf('%d facture(s) générée(s). Les avoirs de bonus ont été pris en compte.', $count)];
    }
}
