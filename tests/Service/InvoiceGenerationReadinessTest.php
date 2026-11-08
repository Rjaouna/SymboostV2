<?php

namespace App\Tests\Service;

use App\Repository\SimTypeRepository;
use App\Service\InvoiceGenerationReadiness;
use PHPUnit\Framework\TestCase;

class InvoiceGenerationReadinessTest extends TestCase
{
    public function testRecordedOrdersDoNotRequireFourHistoricalCatalogCodes(): void
    {
        $repository = $this->createMock(SimTypeRepository::class);
        $repository->expects(self::never())->method('findBy');
        $policy = new InvoiceGenerationReadiness($repository);
        self::assertTrue($policy->isReady());
        self::assertSame([], $policy->getMissingSimTypes());
        self::assertNull($policy->getUnavailableReason());
    }
}
