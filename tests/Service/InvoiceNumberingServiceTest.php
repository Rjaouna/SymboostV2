<?php

namespace App\Tests\Service;

use App\Entity\Facture;
use App\Entity\SymaBusinessConfig;
use App\Repository\SymaBusinessConfigRepository;
use App\Service\InvoiceNumberingService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use PHPUnit\Framework\TestCase;

final class InvoiceNumberingServiceTest extends TestCase
{
    public function testItAssignsAnImmutableDailyInvoiceNumberWithAnAtomicCounter(): void
    {
        $config = (new SymaBusinessConfig())
            ->setPrefixeFacture('SB')
            ->setPrefixeAvoir('AV')
            ->setFormatDateFacture('DDMMYYYY')
            ->setLongueurCompteurFacture(3)
            ->setFormatNomFichierFacture('{type}_{reference}_{client}');
        $repository = $this->createMock(SymaBusinessConfigRepository::class);
        $repository->method('findOneBy')->willReturn($config);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->expects(self::once())
            ->method('executeStatement')
            ->with(self::stringContains('ON DUPLICATE KEY UPDATE'), ['INVOICE', '2026-10-07']);
        $connection->expects(self::once())
            ->method('fetchOne')
            ->with(self::stringContains('SELECT counter_value'), ['INVOICE', '2026-10-07'])
            ->willReturn(4);
        $connection->expects(self::once())->method('commit');

        $invoice = (new Facture())
            ->setType('FAC')
            ->setCreatedAt(new \DateTimeImmutable('2026-10-07 09:30:00'));
        $service = new InvoiceNumberingService($connection, $repository);

        self::assertSame('SB-07102026-004', $service->assignNumber($invoice));
        self::assertSame('SB-07102026-004', $service->assignNumber($invoice));
        self::assertSame('facture_SB-07102026-004_client.pdf', $service->buildDownloadFilename($invoice));
    }

    public function testItUsesASeparateCreditNoteSequenceAndConfiguredDateFormat(): void
    {
        $config = (new SymaBusinessConfig())
            ->setPrefixeFacture('SB')
            ->setPrefixeAvoir('AV')
            ->setFormatDateFacture('YYYYMMDD')
            ->setLongueurCompteurFacture(4)
            ->setFormatNomFichierFacture('{type}_{date}_{reference}');
        $repository = $this->createMock(SymaBusinessConfigRepository::class);
        $repository->method('findOneBy')->willReturn($config);
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('fetchOne')->willReturn(1);

        $creditNote = (new Facture())
            ->setType('AVV')
            ->setCreatedAt(new \DateTimeImmutable('2026-10-07 15:00:00'));
        $service = new InvoiceNumberingService($connection, $repository);

        self::assertSame('AV-20261007-0001', $service->assignNumber($creditNote));
        self::assertSame('avoir_20261007_AV-20261007-0001.pdf', $service->buildDownloadFilename($creditNote));
    }
}
