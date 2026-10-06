<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261004100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link credit notes to their source invoices and correct legacy credit-note VAT signs.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE facture ADD facture_origine_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_FACTURE_ORIGINE ON facture (facture_origine_id)');
        $this->addSql('ALTER TABLE facture ADD CONSTRAINT FK_FACTURE_ORIGINE FOREIGN KEY (facture_origine_id) REFERENCES facture (id) ON DELETE SET NULL');
        $this->addSql("UPDATE facture SET montant_tva = -ABS(montant_tva) WHERE type = 'AVV' AND montant_tva > 0");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE facture DROP FOREIGN KEY FK_FACTURE_ORIGINE');
        $this->addSql('DROP INDEX IDX_FACTURE_ORIGINE ON facture');
        $this->addSql('ALTER TABLE facture DROP facture_origine_id');
    }
}
