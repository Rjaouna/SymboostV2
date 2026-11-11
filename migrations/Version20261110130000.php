<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261110130000 extends AbstractMigration
{
    public function getDescription(): string { return 'Paiements Stripe et réservations de quota indépendantes des commandes et du stock.'; }
    public function up(Schema $schema): void
    {
        $checkout = $schema->createTable('order_checkout');
        $checkout->addColumn('id', 'string', ['length' => 32]);
        $checkout->addColumn('draft', 'string', ['length' => 32]);
        $checkout->addColumn('user_id', 'integer');
        $checkout->addColumn('status', 'string', ['length' => 16]);
        $checkout->addColumn('amount_cents', 'integer');
        $checkout->addColumn('live_mode', 'boolean');
        $checkout->addColumn('created_at', 'datetime_immutable');
        $checkout->addColumn('expires_at', 'datetime_immutable');
        $checkout->addColumn('session_id', 'string', ['length' => 255, 'notnull' => false]);
        $checkout->addColumn('session_url', 'string', ['length' => 2048, 'notnull' => false]);
        $checkout->addColumn('payment_intent_id', 'string', ['length' => 255, 'notnull' => false]);
        $checkout->addColumn('order_id', 'integer', ['notnull' => false]);
        $checkout->addColumn('invoice_id', 'integer', ['notnull' => false]);
        $checkout->setPrimaryKey(['id']);
        foreach (['draft', 'session_id', 'payment_intent_id', 'order_id', 'invoice_id'] as $field) $checkout->addUniqueIndex([$field]);
        $checkout->addIndex(['user_id', 'status'], 'checkout_user_status');
        $checkout->addForeignKeyConstraint('user', ['user_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $checkout->addForeignKeyConstraint('commande', ['order_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $checkout->addForeignKeyConstraint('facture', ['invoice_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $item = $schema->createTable('order_checkout_item');
        $item->addColumn('id', 'integer', ['autoincrement' => true]);
        $item->addColumn('checkout_id', 'string', ['length' => 32]);
        $item->addColumn('sim_type_id', 'integer');
        $item->addColumn('name', 'string', ['length' => 50]);
        foreach (['quantity', 'cards_per_bundle', 'unit_price_cents', 'base_unit_price_cents', 'discount_basis_points'] as $field) $item->addColumn($field, 'integer');
        $item->setPrimaryKey(['id']);
        $item->addIndex(['checkout_id']);
        $item->addIndex(['sim_type_id']);
        $item->addForeignKeyConstraint('order_checkout', ['checkout_id'], ['id'], ['onDelete' => 'CASCADE']);
        $item->addForeignKeyConstraint('sim_type', ['sim_type_id'], ['id'], ['onDelete' => 'RESTRICT']);
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Les références de paiement et factures doivent être conservées.'); }
}
