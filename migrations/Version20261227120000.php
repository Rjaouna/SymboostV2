<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227120000 extends AbstractMigration
{
    public function getDescription(): string { return 'Ordre partagé des types de cartes SIM'; }
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sim_type ADD display_position INT DEFAULT 0 NOT NULL');
    }
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sim_type DROP display_position');
    }
}
