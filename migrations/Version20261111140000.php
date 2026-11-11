<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261111140000 extends AbstractMigration
{
    public function getDescription(): string { return 'Rattachement fiable des factures aux commandes et confirmations de livraison administrateur.'; }
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('invoice_order_link');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('invoice_id', 'integer');
        $table->addColumn('order_id', 'integer');
        $table->addColumn('quantity', 'integer');
        $table->addColumn('delivered_quantity', 'integer', ['notnull' => false]);
        $table->addColumn('confirmed_at', 'datetime_immutable', ['notnull' => false]);
        $table->addColumn('confirmed_by', 'string', ['length' => 180, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['invoice_id']);
        $table->addUniqueIndex(['order_id']);
        $table->addForeignKeyConstraint('facture', ['invoice_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint('commande', ['order_id'], ['id'], ['onDelete' => 'CASCADE']);
    }
    public function postUp(Schema $schema): void
    {
        // Only the existing explicit Stripe references are reliable enough to backfill.
        $this->connection->executeStatement("INSERT INTO invoice_order_link (invoice_id, order_id, quantity, delivered_quantity)
            SELECT p.invoice_id, p.order_id, c.qte,
                CASE WHEN c.status = 'livree' THEN c.qte WHEN c.status = 'en_attente' AND COALESCE(c.qtevalidee, 0) = 0 THEN 0 ELSE NULL END
            FROM order_checkout p JOIN commande c ON c.id = p.order_id JOIN facture f ON f.id = p.invoice_id
            WHERE p.status = 'paid' AND f.type = 'FAC' AND c.qte > 0");
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Les confirmations de livraison doivent être conservées.'); }
}
