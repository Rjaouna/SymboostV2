<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261108170000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class BundleFormatMigrationTest extends TestCase
{
    public function testMigrationPreservesExistingFiveCardRecordsAndGeneratesMysqlSql(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261108170000.php';
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $before = new Schema();
        $tables = ['sim_type', 'chapelet', 'commande', 'commande_item', 'user_sim_usage', 'surprise_campaign', 'surprise_win'];
        foreach ($tables as $name) {
            $table = $before->createTable($name);
            $table->addColumn('id', 'integer');
            $table->addColumn('marker', 'string');
            $table->setPrimaryKey(['id']);
        }
        foreach ($before->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
        foreach ($tables as $table) $connection->insert($table, ['id' => 1, 'marker' => 'historique']);
        $after = clone $before;
        (new Version20261108170000($connection, new NullLogger()))->up($after);
        $diff = $connection->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $connection->executeStatement($sql);
        foreach ($tables as $table) {
            self::assertSame('historique', $connection->fetchOne('SELECT marker FROM '.$table.' WHERE id = 1'));
            self::assertSame(5, (int) $connection->fetchOne('SELECT cards_per_bundle FROM '.$table.' WHERE id = 1'));
        }
        self::assertNull($connection->fetchOne('SELECT operator FROM sim_type WHERE id = 1'));
        $mysql = (new MySQL80Platform())->getAlterSchemaSQL($diff);
        self::assertCount(7, $mysql);
        foreach ($mysql as $sql) self::assertStringContainsString('ADD cards_per_bundle INT DEFAULT 5 NOT NULL', $sql);
        self::assertStringContainsString('ADD operator VARCHAR(80) DEFAULT NULL', $mysql[0]);
    }
}
