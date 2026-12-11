<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261211120000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class FieldTariffMigrationTest extends TestCase
{
    public function testExistingSalesStayUnchangedAndFrozenTariffsCannotBeDropped(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261211120000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $before = new Schema();
        $orders = $before->createTable('commande');
        $orders->addColumn('id', 'integer');
        $orders->addColumn('total', 'string');
        $orders->setPrimaryKey(['id']);
        foreach ($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('commande', ['id' => 1, 'total' => '12.35']);
        $after = clone $before;
        $migration = new Version20261211120000($db, new NullLogger());
        $migration->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        self::assertSame('12.35', $db->fetchOne('SELECT total FROM commande'));
        self::assertNull($db->fetchOne('SELECT field_tariff FROM commande'));
        $db->update('commande', ['field_tariff' => json_encode(['version' => 1, 'totalCents' => 1235])], ['id' => 1]);
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down($after);
    }
}
