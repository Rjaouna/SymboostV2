<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Exception\AbortMigration;
use DoctrineMigrations\Version20261108210000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class BonusTrackingMigrationTest extends TestCase
{
    private function oldSchema(): array
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261108210000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = new Schema();
        foreach (['user', 'bonus', 'limitation'] as $name) { $table = $schema->createTable($name); $table->addColumn('id', 'integer'); $table->setPrimaryKey(['id']); }
        $schema->getTable('bonus')->addColumn('valeur', 'string', ['length' => 50]);
        $schema->getTable('bonus')->addColumn('used', 'boolean', ['notnull' => false]);
        $schema->getTable('limitation')->addColumn('type_carte_id', 'integer', ['notnull' => false]);
        $schema->getTable('limitation')->addColumn('limite', 'integer');
        foreach ($schema->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('user', ['id' => 1]);
        $db->insert('bonus', ['id' => 1, 'valeur' => '20', 'used' => false]);
        $db->insert('limitation', ['id' => 1, 'type_carte_id' => 1, 'limite' => 5]);
        return [$db, $schema];
    }

    public function testExistingHistoryStaysUnknownAndNewColumnsDoNotEraseValues(): void
    {
        [$db, $before] = $this->oldSchema();
        $after = clone $before;
        (new Version20261108210000($db, new NullLogger()))->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        $row = $db->fetchAssociative('SELECT * FROM bonus WHERE id = 1');
        self::assertSame('20', $row['valeur']);
        self::assertNull($row['consumed_cents']);
        self::assertNull($row['cancelled_at']);
        self::assertNull($row['cancelled_by_id']);
        self::assertSame(0, (int) $row['used']);
        self::assertTrue($db->createSchemaManager()->listTableIndexes('limitation')['limitation_type_threshold_unique']->isUnique());
    }

    public function testDuplicateThresholdsAbortMigrationInsteadOfDiscardingOnePrice(): void
    {
        [$db, $schema] = $this->oldSchema();
        $db->insert('limitation', ['id' => 2, 'type_carte_id' => 1, 'limite' => 5]);
        $this->expectException(AbortMigration::class);
        (new Version20261108210000($db, new NullLogger()))->up($schema);
    }
}
