<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string { return 'Motifs des visites sans vente en tournée'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournee_client_history ADD visit_reason VARCHAR(80) DEFAULT NULL, ADD visit_comment TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournee_client_history DROP visit_reason, DROP visit_comment');
    }
}
