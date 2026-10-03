<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003123000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Align SIM serial number index names with Doctrine metadata.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE carte_sim RENAME INDEX UNIQ_CARTE_SIM_SERIAL_NUMBER TO UNIQ_67D57BF4D948EE2');
        $this->addSql('ALTER TABLE pending_sim_cards RENAME INDEX UNIQ_PENDING_SIM_CARDS_SERIAL_NUMBER TO UNIQ_7E597F42D948EE2');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE carte_sim RENAME INDEX UNIQ_67D57BF4D948EE2 TO UNIQ_CARTE_SIM_SERIAL_NUMBER');
        $this->addSql('ALTER TABLE pending_sim_cards RENAME INDEX UNIQ_7E597F42D948EE2 TO UNIQ_PENDING_SIM_CARDS_SERIAL_NUMBER');
    }
}
