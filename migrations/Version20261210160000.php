<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210160000 extends AbstractMigration
{
    public function getDescription(): string { return 'Fige la tournée, la gratuité et le prix de référence de chaque scan terrain sans réattribuer l’historique.'; }
    public function up(Schema $schema): void
    {
        $orders = $schema->getTable('commande');
        $orders->addColumn('field_tour_id', 'integer', ['notnull' => false]);
        $orders->addColumn('field_gift', 'boolean', ['default' => false]);
        $orders->addColumn('field_reference_cents', 'integer', ['notnull' => false]);
        $orders->addForeignKeyConstraint('tournee', ['field_tour_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $orders->addIndex(['user_id', 'field_tour_id', 'type_sim_id'], 'IDX_FIELD_TOUR_ALLOWANCE');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM commande WHERE field_tour_id IS NOT NULL OR field_gift = 1 OR field_reference_cents IS NOT NULL') > 0,
            'Les données des scans par tournée doivent être conservées pour éviter de réattribuer des cadeaux.');
        $orders = $schema->getTable('commande');
        foreach ($orders->getForeignKeys() as $key) if ($key->getLocalColumns() === ['field_tour_id']) $orders->removeForeignKey($key->getName());
        $orders->dropIndex('IDX_FIELD_TOUR_ALLOWANCE');
        foreach (['field_tour_id', 'field_gift', 'field_reference_cents'] as $column) $orders->dropColumn($column);
    }
}
