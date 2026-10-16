<?php

namespace App\Tests\Service;

use App\Service\OrderNumberingService;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class OrderNumberingServiceTest extends TestCase
{
    public function testReservationsStayUniqueBeforeOrdersAreFlushedAndFollowExistingNumbers(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE commande (numero TEXT NOT NULL)');
        $connection->executeStatement('CREATE TABLE order_number_sequence (id INTEGER PRIMARY KEY, counter_value BIGINT NOT NULL)');
        $connection->executeStatement("INSERT INTO commande (numero) VALUES ('CDE_000042')");
        $numbering = new OrderNumberingService($connection);
        self::assertSame('CDE_000043', $numbering->nextNumber());
        self::assertSame('CDE_000044', $numbering->nextNumber());
        $connection->executeStatement("INSERT INTO commande (numero) VALUES ('CDE_000100')");
        self::assertSame('CDE_000101', $numbering->nextNumber());
        $connection->close();
    }
}
