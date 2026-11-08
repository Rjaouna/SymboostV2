<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261104170000 extends AbstractMigration
{
    public function getDescription(): string { return 'Dynamic SIM quotas, per-reseller consumption and frozen order discounts (schema).'; }
    public function preUp(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT COUNT(*) FROM (SELECT code FROM sim_type GROUP BY code HAVING COUNT(*) > 1) duplicate_codes'), 'Des codes SIM sont dupliqués. Résolvez ces doublons avant la migration ; aucun code existant ne sera renommé automatiquement.');
    }
    public function up(Schema $schema): void
    {
        $schema->getTable('quota')->addColumn('discount_percentage', 'decimal', ['precision' => 5, 'scale' => 2, 'default' => '0.00']);
        $types = $schema->getTable('sim_type');
        $types->addColumn('gift_only', 'boolean', ['default' => false]);
        $types->addUniqueIndex(['code'], 'sim_type_code_unique');
        $items = $schema->getTable('commande_item');
        $items->addColumn('base_unit_price_cents', 'integer', ['notnull' => false]);
        $items->addColumn('discount_basis_points', 'integer', ['default' => 0]);
        $items->addColumn('type_name', 'string', ['length' => 50, 'notnull' => false]);
        $limits = $schema->createTable('sim_type_quota');
        $limits->addColumn('id', 'integer', ['autoincrement' => true]);
        $limits->addColumn('quota_id', 'integer');
        $limits->addColumn('sim_type_id', 'integer');
        $limits->addColumn('chapelets', 'integer');
        $limits->setPrimaryKey(['id']);
        $limits->addUniqueIndex(['quota_id', 'sim_type_id'], 'quota_sim_type_unique');
        $limits->addForeignKeyConstraint('quota', ['quota_id'], ['id'], ['onDelete' => 'CASCADE']);
        $limits->addForeignKeyConstraint('sim_type', ['sim_type_id'], ['id'], ['onDelete' => 'CASCADE']);
        $usage = $schema->createTable('user_sim_usage');
        $usage->addColumn('id', 'integer', ['autoincrement' => true]);
        $usage->addColumn('user_id', 'integer');
        $usage->addColumn('sim_type_id', 'integer');
        $usage->addColumn('used', 'integer');
        $usage->addColumn('bonus_chapelets', 'integer');
        $usage->addColumn('bonus_ttc_cents', 'bigint');
        $usage->setPrimaryKey(['id']);
        $usage->addUniqueIndex(['user_id', 'sim_type_id'], 'user_sim_usage_unique');
        $usage->addForeignKeyConstraint('user', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
        $usage->addForeignKeyConstraint('sim_type', ['sim_type_id'], ['id'], ['onDelete' => 'RESTRICT']);
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Les nouveaux types et tarifs nécessitent une restauration de sauvegarde, pas une conversion vers les quatre anciens compteurs.'); }
}
