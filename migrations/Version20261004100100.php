<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261004100100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Align the credit-note source-invoice index with Doctrine metadata.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE facture RENAME INDEX IDX_FACTURE_ORIGINE TO IDX_FE866410EA98768A');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE facture RENAME INDEX IDX_FE866410EA98768A TO IDX_FACTURE_ORIGINE');
    }
}
