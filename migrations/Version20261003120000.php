<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Protect SIM card publication with unique serial number constraints.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CARTE_SIM_SERIAL_NUMBER ON carte_sim (serial_number)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_PENDING_SIM_CARDS_SERIAL_NUMBER ON pending_sim_cards (serial_number)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_CARTE_SIM_SERIAL_NUMBER ON carte_sim');
        $this->addSql('DROP INDEX UNIQ_PENDING_SIM_CARDS_SERIAL_NUMBER ON pending_sim_cards');
    }
}
