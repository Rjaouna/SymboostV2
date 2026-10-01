<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260930094557 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Align the user mobile phone length with the entity mapping.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user CHANGE telephone_mobile telephone_mobile VARCHAR(20) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user CHANGE telephone_mobile telephone_mobile VARCHAR(10) NOT NULL');
    }
}
