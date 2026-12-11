<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261210220000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class TourGiftDiscountMigrationTest extends TestCase
{
    public function testHistoricalInvoiceLinesKeepTheirAmountsAndNewDiscountsArePreserved(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261210220000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $before = new Schema();
        $line = $before->createTable('ligne_facture');
        $line->addColumn('id', 'integer');
        $line->addColumn('montant_total_ht', 'float');
        $line->setPrimaryKey(['id']);
        foreach ($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('ligne_facture', ['id' => 1, 'montant_total_ht' => 0]);
        $db->insert('ligne_facture', ['id' => 2, 'montant_total_ht' => 25]);
        $after = clone $before;
        $migration = new Version20261210220000($db, new NullLogger());
        $migration->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        self::assertSame(25.0, (float) $db->fetchOne('SELECT SUM(montant_total_ht) FROM ligne_facture'));
        self::assertSame(0, (int) $db->fetchOne('SELECT SUM(offered_discount_ht_cents) FROM ligne_facture'));
        $db->executeStatement('UPDATE ligne_facture SET offered_discount_ht_cents = 4000000000 WHERE id = 1');
        self::assertSame(4000000000, (int) $db->fetchOne('SELECT offered_discount_ht_cents FROM ligne_facture WHERE id = 1'));
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down($after);
    }
}
