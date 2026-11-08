<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\{Connection, DriverManager};
use Doctrine\DBAL\Schema\Schema;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2).'/migrations/Version20261104170000.php';
require_once dirname(__DIR__, 2).'/migrations/Version20261104170100.php';

final class DynamicQuotaMigrationTest extends TestCase
{
    private function legacy(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = new Schema();
        foreach (['user', 'quota', 'sim_type', 'commande_item'] as $name) {
            $table = $schema->createTable($name);
            $table->addColumn('id', 'integer');
            $table->setPrimaryKey(['id']);
        }
        foreach ([5, 10, 15, 20] as $value) {
            $schema->getTable('user')->addColumn('sim'.$value.'_usage', 'integer', ['default' => 0]);
            $schema->getTable('user')->addColumn('sim'.$value.'_bonus', 'integer', ['default' => 0]);
            $schema->getTable('quota')->addColumn('sim'.$value.'_quota', 'string', ['default' => '20']);
        }
        $types = $schema->getTable('sim_type');
        foreach (['nom', 'code', 'prix'] as $column) $types->addColumn($column, 'string', ['length' => 50]);
        $schema->getTable('commande_item')->addColumn('sim_type_id', 'integer');
        $schema->getTable('commande_item')->addColumn('unit_price_cents', 'integer');
        foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
        $connection->insert('quota', ['id' => 1]);
        $connection->insert('user', ['id' => 1, 'sim5_usage' => 3, 'sim5_bonus' => 2]);
        foreach ([[1, 'Carte SIM 5', 'cartesim05'], [2, 'Carte alternative', 'sim5'], [3, 'Carte SIM 25', 'cartesim25'], [4, 'Cartes offertes', 'carteoffert']] as [$id, $name, $code]) {
            $connection->insert('sim_type', ['id' => $id, 'nom' => $name, 'code' => $code, 'prix' => '3.00']);
        }
        $connection->insert('commande_item', ['id' => 1, 'sim_type_id' => 1, 'unit_price_cents' => 125]);
        return $connection;
    }

    private function migrateSchema(Connection $connection): void
    {
        $before = $connection->createSchemaManager()->introspectSchema();
        $after = clone $before;
        $migration = new \DoctrineMigrations\Version20261104170000($connection, new NullLogger());
        $migration->preUp($before);
        $migration->up($after);
        $diff = $connection->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $connection->executeStatement($sql);
    }

    public function testLimitsConsumptionPendingCreditsAndHistoricalPricesSurviveTheCutover(): void
    {
        $connection = $this->legacy();
        $this->migrateSchema($connection);
        $migration = new \DoctrineMigrations\Version20261104170100($connection, new NullLogger());
        $migration->up($connection->createSchemaManager()->introspectSchema());
        $connection->transactional(function () use ($migration, $connection): void {
            foreach ($migration->getSql() as $query) $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        });
        self::assertSame(20, (int) $connection->fetchOne('SELECT chapelets FROM sim_type_quota WHERE sim_type_id = 1'));
        self::assertSame(3, (int) $connection->fetchOne('SELECT used FROM user_sim_usage WHERE sim_type_id = 1'));
        self::assertSame(3, (int) $connection->fetchOne('SELECT used FROM user_sim_usage WHERE sim_type_id = 2'));
        self::assertSame(3600, (int) $connection->fetchOne('SELECT SUM(bonus_ttc_cents) FROM user_sim_usage'));
        self::assertSame(2, (int) $connection->fetchOne('SELECT SUM(bonus_chapelets) FROM user_sim_usage'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM sim_type_quota WHERE sim_type_id = 3'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT gift_only FROM sim_type WHERE id = 4'));
        self::assertSame(125, (int) $connection->fetchOne('SELECT unit_price_cents FROM commande_item WHERE id = 1'));
        self::assertSame(125, (int) $connection->fetchOne('SELECT base_unit_price_cents FROM commande_item WHERE id = 1'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT discount_basis_points FROM commande_item WHERE id = 1'));
        self::assertSame('cartesim05', $connection->fetchOne('SELECT code FROM sim_type WHERE id = 1'));
    }

    public function testDuplicateCodesStopBeforeAnySchemaChange(): void
    {
        $connection = $this->legacy();
        $connection->update('sim_type', ['code' => 'cartesim05'], ['id' => 2]);
        try { $this->migrateSchema($connection); self::fail('Duplicate identifiers were accepted'); }
        catch (\Doctrine\Migrations\Exception\AbortMigration $exception) { self::assertStringContainsString('dupliqués', $exception->getMessage()); }
        self::assertFalse($connection->createSchemaManager()->introspectTable('quota')->hasColumn('discount_percentage'));
    }
}
