<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261028190000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add requested SIM product lines to existing orders and persist reseller confirmation identities.'; }
    public function up(Schema $schema): void
    {
        $orders = $schema->getTable('commande');
        $orders->changeColumn('type_sim_id', ['notnull' => false]);
        $orders->addColumn('client_request_token', 'string', ['length' => 32, 'notnull' => false]);
        $orders->addUniqueIndex(['client_request_token'], 'UNIQ_ORDER_CLIENT_REQUEST');
        $items = $schema->createTable('commande_item');
        $items->addColumn('id', 'integer', ['autoincrement' => true]);
        $items->addColumn('commande_id', 'integer');
        $items->addColumn('sim_type_id', 'integer');
        $items->addColumn('quantity', 'integer');
        $items->addColumn('validated_quantity', 'integer');
        $items->addColumn('unit_price_cents', 'integer');
        $items->setPrimaryKey(['id']);
        $items->addUniqueIndex(['commande_id', 'sim_type_id'], 'commande_item_type');
        $items->addIndex(['sim_type_id']);
        $items->addForeignKeyConstraint('commande', ['commande_id'], ['id'], ['onDelete' => 'CASCADE']);
        $items->addForeignKeyConstraint('sim_type', ['sim_type_id'], ['id'], ['onDelete' => 'RESTRICT']);
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Grouped orders and their product history must be preserved.'); }
}
