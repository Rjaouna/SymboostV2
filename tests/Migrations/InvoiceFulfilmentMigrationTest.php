<?php

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261111140000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class InvoiceFulfilmentMigrationTest extends TestCase
{
    public function testOnlyExplicitPaidInvoiceLinksAreRestoredAndUnconfirmedDeliveryStaysUnknown(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261111140000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $before = new Schema();
        $invoice = $before->createTable('facture');
        $invoice->addColumn('id', 'integer');
        $invoice->addColumn('type', 'string');
        $invoice->setPrimaryKey(['id']);
        $order = $before->createTable('commande');
        $order->addColumn('id', 'integer');
        $order->addColumn('qte', 'integer');
        $order->addColumn('qtevalidee', 'integer');
        $order->addColumn('status', 'string');
        $order->setPrimaryKey(['id']);
        $checkout = $before->createTable('order_checkout');
        $checkout->addColumn('id', 'integer');
        $checkout->addColumn('invoice_id', 'integer');
        $checkout->addColumn('order_id', 'integer');
        $checkout->addColumn('status', 'string');
        $checkout->setPrimaryKey(['id']);
        foreach ($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);

        foreach (range(1, 7) as $id) {
            $db->insert('facture', ['id' => $id, 'type' => $id === 5 ? 'AVV' : 'FAC']);
            $db->insert('commande', ['id' => $id, 'qte' => $id === 6 ? 0 : 10, 'qtevalidee' => $id === 1 ? 0 : 10, 'status' => [1 => 'en_attente', 3 => 'livree'][$id] ?? 'validee']);
            if ($id !== 7) $db->insert('order_checkout', ['id' => $id, 'invoice_id' => $id, 'order_id' => $id, 'status' => $id === 4 ? 'pending' : 'paid']);
        }

        $after = clone $before;
        $migration = new Version20261111140000($db, new NullLogger());
        $migration->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        $migration->postUp($after);

        $links = $db->fetchAllAssociative('SELECT invoice_id, order_id, quantity, delivered_quantity, confirmed_at, confirmed_by FROM invoice_order_link ORDER BY order_id');
        self::assertCount(3, $links);
        self::assertSame([1, 2, 3], array_map('intval', array_column($links, 'order_id')));
        self::assertSame([1, 2, 3], array_map('intval', array_column($links, 'invoice_id')));
        self::assertSame(0, (int) $links[0]['delivered_quantity']);
        self::assertNull($links[1]['delivered_quantity']);
        self::assertSame(10, (int) $links[2]['delivered_quantity']);
        foreach ($links as $link) {
            self::assertSame(10, (int) $link['quantity']);
            self::assertNull($link['confirmed_at']);
            self::assertNull($link['confirmed_by']);
        }
        self::assertSame(7, (int) $db->fetchOne('SELECT COUNT(*) FROM commande'));
        self::assertSame('validee', $db->fetchOne('SELECT status FROM commande WHERE id = 7'));
    }
}
