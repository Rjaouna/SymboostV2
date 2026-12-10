<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210120000 extends AbstractMigration
{
    public function getDescription(): string { return 'Reçus idempotents des factures de ventes terrain, rattachés au commercial et au client.'; }
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('field_sale_invoice');
        $table->addColumn('id', 'string', ['length' => 36]);
        $table->addColumn('client_id', 'integer');
        $table->addColumn('seller_id', 'integer');
        $table->addColumn('invoice_id', 'integer');
        $table->addColumn('request_hash', 'string', ['length' => 64]);
        $table->addColumn('created_at', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['invoice_id']);
        foreach (['client_id' => 'user', 'seller_id' => 'user', 'invoice_id' => 'facture'] as $column => $target) {
            $table->addForeignKeyConstraint($target, [$column], ['id'], ['onDelete' => 'CASCADE']);
        }
        // Do not infer the seller of historical sales from a possibly duplicated name.
        $orders = $schema->getTable('commande');
        $orders->addColumn('field_seller_id', 'integer', ['notnull' => false]);
        $orders->addForeignKeyConstraint('user', ['field_seller_id'], ['id'], ['onDelete' => 'RESTRICT']);
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM field_sale_invoice') > 0, 'Les reçus de facturation terrain doivent être conservés pour éviter les doublons.');
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM commande WHERE field_seller_id IS NOT NULL') > 0, 'Les rattachements des ventes terrain aux commerciaux doivent être conservés.');
        $orders = $schema->getTable('commande');
        foreach ($orders->getForeignKeys() as $key) if ($key->getLocalColumns() === ['field_seller_id']) $orders->removeForeignKey($key->getName());
        $orders->dropColumn('field_seller_id');
        $schema->dropTable('field_sale_invoice');
    }
}
