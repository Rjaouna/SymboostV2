<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Allow official company names and legal forms returned by the SIRET lookup.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE syma_business_config CHANGE raison_sociale raison_sociale VARCHAR(170) NOT NULL, CHANGE forme_juridique forme_juridique VARCHAR(120) NOT NULL, CHANGE numero_siret numero_siret VARCHAR(14) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE syma_business_config CHANGE raison_sociale raison_sociale VARCHAR(50) NOT NULL, CHANGE forme_juridique forme_juridique VARCHAR(50) NOT NULL, CHANGE numero_siret numero_siret VARCHAR(50) NOT NULL');
    }
}
