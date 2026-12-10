<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261210160000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class TourGiftQuotaMigrationTest extends TestCase
{
    public function testExistingSalesKeepTheirAmountsAndDoNotAcquireAnInventedTour(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261210160000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $before = new Schema();
        foreach (['user', 'tournee', 'sim_type', 'commande'] as $name) {
            $table = $before->createTable($name);
            $table->addColumn('id', 'integer');
            $table->setPrimaryKey(['id']);
        }
        $orders = $before->getTable('commande');
        $orders->addColumn('user_id', 'integer');
        $orders->addColumn('type_sim_id', 'integer');
        $orders->addColumn('total', 'string');
        foreach ($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('commande', ['id' => 1, 'user_id' => 1, 'type_sim_id' => 1, 'total' => '100.00']);
        $after = clone $before;
        $migration = new Version20261210160000($db, new NullLogger());
        $migration->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        $row = $db->fetchAssociative('SELECT * FROM commande WHERE id = 1');
        self::assertSame('100.00', $row['total']);
        self::assertNull($row['field_tour_id']);
        self::assertNull($row['field_reference_cents']);
        self::assertSame(0, (int) $row['field_gift']);
        self::assertTrue($after->getTable('commande')->hasIndex('IDX_FIELD_TOUR_ALLOWANCE'));
        $db->executeStatement('UPDATE commande SET field_reference_cents = 10000 WHERE id = 1');
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down($after);
    }
}
