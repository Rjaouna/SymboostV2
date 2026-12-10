<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261210200000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class CommercialVisitMigrationTest extends TestCase
{
    public function testExistingReceiptsArePreservedWithoutInventingACompletedVisit(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261210200000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $before = new Schema();
        $table = $before->createTable('field_sale_invoice');
        $table->addColumn('id', 'string', ['length' => 36]);
        $table->setPrimaryKey(['id']);
        foreach ($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('field_sale_invoice', ['id' => 'existing-receipt']);
        $after = clone $before;
        $migration = new Version20261210200000($db, new NullLogger());
        $migration->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM field_sale_invoice'));
        self::assertNull($db->fetchOne('SELECT tour_id FROM field_sale_invoice'));
        self::assertSame(0, (int) $db->fetchOne('SELECT visit_completed FROM field_sale_invoice'));
        $db->executeStatement('UPDATE field_sale_invoice SET tour_id = 1, visit_completed = 1');
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down($after);
    }
}
