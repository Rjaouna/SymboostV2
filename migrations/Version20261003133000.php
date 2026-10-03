<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003133000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store a payment date only after an invoice has been paid.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE facture MODIFY paiement_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
        $this->addSql("UPDATE facture SET paiement_at = NULL WHERE statut_paiement <> 'Payé'");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(true, 'This data migration cannot safely be reversed.');
    }
}
