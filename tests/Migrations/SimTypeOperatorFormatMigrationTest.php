<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261108220000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class SimTypeOperatorFormatMigrationTest extends TestCase
{
    public function testBackfillLinksOnlyUnambiguousCompatibleFormatsAndPreservesLegacyValues(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261108220000.php';
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        $before = new Schema();
        $formats = $before->createTable('chapelet_code_format');
        $formats->addColumn('id', 'integer'); $formats->setPrimaryKey(['id']);
        $formats->addColumn('nom', 'string'); $formats->addColumn('prefixe', 'string'); $formats->addColumn('nombre_chiffres', 'integer');
        $types = $before->createTable('sim_type');
        $types->addColumn('id', 'integer'); $types->setPrimaryKey(['id']);
        $types->addColumn('operator', 'string', ['notnull' => false]);
        $types->addColumn('cards_per_bundle', 'integer');
        $bundles = $before->createTable('chapelet');
        $bundles->addColumn('id', 'integer'); $bundles->setPrimaryKey(['id']);
        $bundles->addColumn('code_chapelet', 'string'); $bundles->addColumn('type_cartes_id', 'integer');
        foreach ($before->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
        foreach ([[1, 'Syma', 'SBL', 11], [2, 'SFR', 'SFR', 13], [3, 'Même nom', 'AAA', 9], [4, 'Même nom', 'BBB', 9]] as [$id, $name, $prefix, $digits]) {
            $connection->insert('chapelet_code_format', ['id' => $id, 'nom' => $name, 'prefixe' => $prefix, 'nombre_chiffres' => $digits]);
        }
        foreach ([1 => ' syma ', 2 => 'SFR', 3 => 'Inconnu', 4 => null, 5 => null, 6 => 'Même nom', 7 => 'SFR', 8 => 'Même nom'] as $id => $label) {
            $connection->insert('sim_type', ['id' => $id, 'operator' => $label, 'cards_per_bundle' => $id === 2 ? 10 : 5]);
        }
        foreach ([[1, 1, 'SBL12345678901'], [2, 4, 'SFR1234567890123'], [3, 7, 'SBL12345678901'], [4, 8, 'AAA123456789']] as [$id, $type, $code]) {
            $connection->insert('chapelet', ['id' => $id, 'type_cartes_id' => $type, 'code_chapelet' => $code]);
        }
        $after = clone $before;
        $migration = new Version20261108220000($connection, new NullLogger());
        $migration->up($after);
        $diff = $connection->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $connection->executeStatement($sql);
        $migration->postUp($after);
        foreach ([1 => 1, 2 => 2, 3 => null, 4 => 2, 5 => null, 6 => null, 7 => null, 8 => 3] as $id => $expected) {
            $actual = $connection->fetchOne('SELECT chapelet_code_format_id FROM sim_type WHERE id = ?', [$id]);
            self::assertSame($expected, $actual === null ? null : (int) $actual);
        }
        self::assertSame(' syma ', $connection->fetchOne('SELECT operator FROM sim_type WHERE id = 1'));
        self::assertSame('Inconnu', $connection->fetchOne('SELECT operator FROM sim_type WHERE id = 3'));
        self::assertSame(10, (int) $connection->fetchOne('SELECT cards_per_bundle FROM sim_type WHERE id = 2'));
        self::assertSame(4, (int) $connection->fetchOne('SELECT COUNT(*) FROM chapelet'));
        $this->expectException(\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException::class);
        $connection->delete('chapelet_code_format', ['id' => 1]);
    }
}
