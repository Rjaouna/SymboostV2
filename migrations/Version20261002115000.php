<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261002115000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Align the chapelet code format unique index with Doctrine mapping.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chapelet_code_format RENAME INDEX UNIQ_CHAPELET_CODE_FORMAT_PREFIXE TO UNIQ_33CC040DE54965FB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chapelet_code_format RENAME INDEX UNIQ_33CC040DE54965FB TO UNIQ_CHAPELET_CODE_FORMAT_PREFIXE');
    }
}
