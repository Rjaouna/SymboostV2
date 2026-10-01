<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261001070000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the configurable application logo to the SYM Boost business configuration.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE syma_business_config ADD logo_filename VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE syma_business_config DROP logo_filename');
    }
}
