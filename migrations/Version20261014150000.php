<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261014150000 extends AbstractMigration
{
    public function getDescription(): string { return 'Surprise gift campaigns, timed appearances, winners, engagement and gift markers on existing orders and invoices.'; }

    public function up(Schema $schema): void
    {
        $campaign = $schema->createTable('surprise_campaign');
        $campaign->addColumn('id', 'integer', ['autoincrement' => true]);
        $campaign->setPrimaryKey(['id']);
        foreach (['name' => 160, 'status' => 20, 'daily_start' => 5, 'daily_end' => 5, 'timezone' => 64, 'audience' => 20, 'random_seed' => 64] as $name => $length) { $campaign->addColumn($name, 'string', ['length' => $length]); }
        foreach (['quantity', 'appearances_per_day', 'display_minutes', 'claim_minutes', 'max_winners', 'max_wins_per_reseller', 'wins_count', 'schedule_version', 'completed_step', 'revision'] as $name) { $campaign->addColumn($name, 'integer'); }
        foreach (['sim_type_id', 'unit_price_cents'] as $name) { $campaign->addColumn($name, 'integer', ['notnull' => false]); }
        foreach (['starts_at', 'ends_at'] as $name) { $campaign->addColumn($name, 'datetime_immutable', ['notnull' => false]); }
        foreach (['created_at', 'updated_at'] as $name) { $campaign->addColumn($name, 'datetime_immutable'); }
        $campaign->addForeignKeyConstraint('sim_type', ['sim_type_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $campaign->addIndex(['status', 'starts_at', 'ends_at'], 'surprise_campaign_period');

        $audience = $schema->createTable('surprise_campaign_reseller');
        foreach (['surprise_campaign_id', 'user_id'] as $name) { $audience->addColumn($name, 'integer'); }
        $audience->setPrimaryKey(['surprise_campaign_id', 'user_id']);
        $audience->addForeignKeyConstraint('surprise_campaign', ['surprise_campaign_id'], ['id'], ['onDelete' => 'CASCADE']);
        $audience->addForeignKeyConstraint('user', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);

        $appearance = $schema->createTable('surprise_appearance');
        $appearance->addColumn('id', 'integer', ['autoincrement' => true]);
        $appearance->setPrimaryKey(['id']);
        foreach (['campaign_id', 'reseller_id', 'schedule_version', 'slot_number'] as $name) { $appearance->addColumn($name, 'integer'); }
        $appearance->addColumn('day', 'string', ['length' => 10]);
        foreach (['starts_at', 'ends_at', 'claim_until', 'first_seen_at'] as $name) { $appearance->addColumn($name, 'datetime_immutable'); }
        $appearance->addForeignKeyConstraint('surprise_campaign', ['campaign_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $appearance->addForeignKeyConstraint('user', ['reseller_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $appearance->addUniqueIndex(['campaign_id', 'reseller_id', 'day', 'schedule_version', 'slot_number'], 'surprise_appearance_slot');

        $win = $schema->createTable('surprise_win');
        $win->addColumn('id', 'integer', ['autoincrement' => true]);
        $win->setPrimaryKey(['id']);
        foreach (['campaign_id', 'reseller_id', 'appearance_id', 'commande_id', 'invoice_id', 'credit_note_id', 'quantity'] as $name) { $win->addColumn($name, 'integer'); }
        $win->addColumn('gift_name', 'string', ['length' => 255]);
        $win->addColumn('created_at', 'datetime_immutable');
        foreach (['campaign_id' => 'surprise_campaign', 'reseller_id' => 'user', 'appearance_id' => 'surprise_appearance', 'commande_id' => 'commande', 'invoice_id' => 'facture', 'credit_note_id' => 'facture'] as $column => $table) { $win->addForeignKeyConstraint($table, [$column], ['id'], ['onDelete' => 'RESTRICT']); }
        foreach (['appearance_id', 'commande_id', 'invoice_id', 'credit_note_id'] as $column) { $win->addUniqueIndex([$column]); }
        $win->addIndex(['campaign_id', 'reseller_id'], 'surprise_win_reseller');

        $activity = $schema->createTable('surprise_activity_daily');
        $activity->addColumn('id', 'integer', ['autoincrement' => true]);
        $activity->setPrimaryKey(['id']);
        foreach (['reseller_id', 'logins', 'dashboard_visits'] as $name) { $activity->addColumn($name, 'integer'); }
        $activity->addColumn('day', 'string', ['length' => 10]);
        $activity->addColumn('last_seen_at', 'datetime_immutable');
        $activity->addForeignKeyConstraint('user', ['reseller_id'], ['id'], ['onDelete' => 'CASCADE']);
        $activity->addUniqueIndex(['reseller_id', 'day'], 'surprise_activity_user_day');

        $sequence = $schema->createTable('order_number_sequence');
        $sequence->addColumn('id', 'integer');
        $sequence->addColumn('counter_value', 'bigint');
        $sequence->setPrimaryKey(['id']);
        $schema->getTable('commande')->addColumn('gift', 'boolean', ['default' => false]);
        $schema->getTable('facture')->addColumn('gift', 'boolean', ['default' => false]);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Gift wins and accounting links must be retained. Restore a reviewed backup to remove this module.');
    }
}
