<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Repository\FactureRepository;
use App\Service\InvoiceGenerationReadiness;
use App\Service\InvoiceNumberingService;
use App\Repository\SymaBusinessConfigRepository;
use Doctrine\DBAL\Connection;
use App\Service\InvoiceService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class InvoiceServiceTest extends TestCase
{
    public function testItDoesNotReadOrWriteInvoiceDataWhenConfigurationIsIncomplete(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getRepository');
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::never())->method('flush');

        $readiness = $this->createMock(InvoiceGenerationReadiness::class);
        $readiness->expects(self::exactly(2))->method('isReady')->willReturn(false);

        $factureRepository = $this->createMock(FactureRepository::class);
        $invoiceNumbering = new InvoiceNumberingService(
            $this->createMock(Connection::class),
            $this->createMock(SymaBusinessConfigRepository::class),
        );
        $invoiceService = new InvoiceService($entityManager, $readiness, $factureRepository, $invoiceNumbering);

        self::assertFalse($invoiceService->generateInvoiceForUser(new User()));
        self::assertFalse($invoiceService->generateInvoicesForAllUsers());
    }
}
