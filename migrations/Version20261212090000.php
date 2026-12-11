<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212090000 extends AbstractMigration
{
    public function getDescription(): string { return 'Ajoute le carnet privé des adresses de livraison et fige le destinataire des nouvelles commandes et tentatives de paiement.'; }
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('shipping_address');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('owner_id', 'integer');
        foreach (['label' => 80, 'recipient' => 180, 'address_line1' => 255, 'postal_code' => 20, 'city' => 120, 'country_code' => 2] as $name => $length) $table->addColumn($name, 'string', ['length' => $length]);
        $table->addColumn('address_line2', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('phone', 'string', ['length' => 40, 'notnull' => false]);
        $table->addColumn('is_default', 'boolean', ['default' => false]);
        $table->addColumn('active', 'boolean', ['default' => true]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['owner_id', 'active'], 'shipping_owner_active');
        $table->addForeignKeyConstraint($schema->getTable('user'), ['owner_id'], ['id'], ['onDelete' => 'CASCADE']);
        foreach (['commande', 'order_checkout'] as $name) $schema->getTable($name)->addColumn('shipping_address_snapshot', 'json', ['notnull' => false]);
    }
    public function down(Schema $schema): void
    {
        $used = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM shipping_address')
            + (int) $this->connection->fetchOne('SELECT COUNT(*) FROM commande WHERE shipping_address_snapshot IS NOT NULL')
            + (int) $this->connection->fetchOne('SELECT COUNT(*) FROM order_checkout WHERE shipping_address_snapshot IS NOT NULL');
        $this->abortIf($used > 0, 'Les adresses et destinations déjà enregistrées doivent être conservées.');
        $schema->dropTable('shipping_address');
        foreach (['commande', 'order_checkout'] as $name) $schema->getTable($name)->dropColumn('shipping_address_snapshot');
    }
}
