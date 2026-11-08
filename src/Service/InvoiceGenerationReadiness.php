<?php

namespace App\Service;

use App\Repository\SimTypeRepository;

/** Billing uses recorded order/bonus amounts; no historical product code is required. */
class InvoiceGenerationReadiness
{
    public function __construct(SimTypeRepository $simTypeRepository) {}
    public function getMissingSimTypes(): array { return []; }
    public function isReady(): bool { return true; }
    public function getUnavailableReason(?array $missingSimTypes = null): ?string { return null; }
}
