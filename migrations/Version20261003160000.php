<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track recent user activity for the administrator dashboard.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD last_active_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_8D93D64979B6B067 ON user (last_active_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_8D93D64979B6B067 ON user');
        $this->addSql('ALTER TABLE user DROP last_active_at');
    }
}
