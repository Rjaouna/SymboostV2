<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261212090000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ShippingAddressMigrationTest extends TestCase
{
    public function testMigrationPreservesHistoricalDestinationsAndProtectsUsedSnapshots(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261212090000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $before = new Schema();
        foreach (['user', 'commande', 'order_checkout'] as $name) {
            $table = $before->createTable($name); $table->addColumn('id', 'integer'); $table->setPrimaryKey(['id']);
        }
        foreach ($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('commande', ['id' => 1]); $db->insert('order_checkout', ['id' => 1]);
        $after = clone $before; $migration = new Version20261212090000($db, new NullLogger()); $migration->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        self::assertNull($db->fetchOne('SELECT shipping_address_snapshot FROM commande'));
        self::assertNull($db->fetchOne('SELECT shipping_address_snapshot FROM order_checkout'));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM shipping_address'));
        self::assertCount(1, $db->createSchemaManager()->listTableForeignKeys('shipping_address'));
        self::assertSame('CASCADE', $db->createSchemaManager()->listTableForeignKeys('shipping_address')[0]->onDelete());
        $db->update('commande', ['shipping_address_snapshot' => json_encode(['addressLine1' => 'Adresse confirmée'])], ['id' => 1]);
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down($after);
    }
}
