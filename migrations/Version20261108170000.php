<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261108170000 extends AbstractMigration
{
    public function getDescription(): string { return 'Opérateur et conditionnement par type SIM, avec format historique figé sur les stocks, commandes, cadeaux et échanges de bonus.'; }

    public function up(Schema $schema): void
    {
        $schema->getTable('sim_type')->addColumn('operator', 'string', ['length' => 80, 'notnull' => false]);
        // All existing records were handled by the five-card system. Never infer a
        // different historical size from a product name or operator.
        foreach (['sim_type', 'chapelet', 'commande', 'commande_item', 'user_sim_usage', 'surprise_campaign', 'surprise_win'] as $table) {
            $schema->getTable($table)->addColumn('cards_per_bundle', 'integer', ['default' => 5]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Des chapelets de formats différents ne peuvent pas être reconvertis en lots de cinq sans perdre leur historique.');
    }
}
