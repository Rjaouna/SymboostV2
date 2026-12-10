<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261210120000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class FieldSaleInvoiceMigrationTest extends TestCase
{
    public function testMigrationPreservesExistingRowsAndAddsUniqueReceiptsAndSellerOwnership(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261210120000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('PRAGMA foreign_keys = ON');
        $before = new Schema();
        foreach (['user', 'facture', 'commande'] as $name) {
            $table = $before->createTable($name);
            $table->addColumn('id', 'integer');
            $table->setPrimaryKey(['id']);
        }
        foreach ($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        foreach (['user', 'facture', 'commande'] as $table) $db->insert($table, ['id' => 1]);
        $after = clone $before;
        $migration = new Version20261210120000($db, new NullLogger());
        $migration->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM commande'));
        self::assertNull($db->fetchOne('SELECT field_seller_id FROM commande WHERE id = 1'));
        $receipt = ['id' => '11111111-1111-4111-8111-111111111111', 'client_id' => 1, 'seller_id' => 1, 'invoice_id' => 1, 'request_hash' => str_repeat('a', 64), 'created_at' => '2026-12-10 12:00:00'];
        $db->insert('field_sale_invoice', $receipt);
        try {
            $db->insert('field_sale_invoice', array_replace($receipt, ['id' => '22222222-2222-4222-8222-222222222222']));
            self::fail('A single invoice cannot have two operation receipts.');
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) { self::assertTrue(true); }
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM field_sale_invoice'));
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down($after);
    }
}
