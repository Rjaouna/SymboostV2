<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261111170000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class CheckoutEmailMigrationTest extends TestCase
{
    public function testExistingRequestsKeepAnUnknownEmailUntilTheyAreExplicitlyReplaced(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261111170000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $before = new Schema();
        $table = $before->createTable('order_checkout');
        $table->addColumn('id', 'integer');
        $table->addColumn('status', 'string');
        $table->addColumn('session_id', 'string');
        $table->setPrimaryKey(['id']);
        foreach ($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('order_checkout', ['id' => 1, 'status' => 'pending', 'session_id' => 'cs_test_original']);
        $after = clone $before;
        $migration = new Version20261111170000($db, new NullLogger());
        $migration->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        self::assertSame(['status' => 'pending', 'session_id' => 'cs_test_original', 'customer_email' => null],
            $db->fetchAssociative('SELECT status, session_id, customer_email FROM order_checkout'));
        $db->insert('order_checkout', ['id' => 2, 'status' => 'pending', 'session_id' => 'cs_test_prefilled', 'customer_email' => 'revendeur@example.test']);
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down(clone $after);
    }
}
