<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261110130000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class StripeCheckoutMigrationTest extends TestCase
{
    public function testPaymentTablesAreAddedWithoutChangingExistingOrders(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261110130000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = new Schema();
        foreach (['user', 'commande', 'facture', 'sim_type'] as $name) {
            $table = $schema->createTable($name); $table->addColumn('id', 'integer'); $table->setPrimaryKey(['id']);
        }
        foreach ($schema->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('commande', ['id' => 42]);
        $after = clone $schema;
        (new Version20261110130000($db, new NullLogger()))->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($schema, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        self::assertSame(42, (int) $db->fetchOne('SELECT id FROM commande'));
        self::assertTrue($db->createSchemaManager()->tablesExist(['order_checkout', 'order_checkout_item']));
        $db->insert('user', ['id' => 1]);
        $db->insert('order_checkout', ['id' => str_repeat('a', 32), 'draft' => str_repeat('b', 32), 'user_id' => 1, 'status' => 'pending', 'amount_cents' => 100, 'live_mode' => false, 'created_at' => '2026-11-10 12:00:00', 'expires_at' => '2026-11-10 12:30:00']);
        self::assertSame(100, (int) $db->fetchOne('SELECT amount_cents FROM order_checkout'));
    }
}
