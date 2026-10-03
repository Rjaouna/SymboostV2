<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261002130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds an index used by the open orders scan station.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IDX_COMMANDE_CLIENT_STATUS ON commande (code_client, status)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_COMMANDE_CLIENT_STATUS ON commande');
    }
}
