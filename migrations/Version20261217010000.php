<?php

declare(strict_types=1);
namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Modèles personnalisables et historique des envois'; }
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE email_template (`key` VARCHAR(80) NOT NULL, name VARCHAR(180) NOT NULL, category VARCHAR(100) NOT NULL, description VARCHAR(255) NOT NULL, variables JSON NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', original JSON NOT NULL, draft JSON DEFAULT NULL, published JSON DEFAULT NULL, versions JSON NOT NULL, version INT NOT NULL, updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', author VARCHAR(180) DEFAULT NULL, PRIMARY KEY(`key`)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE email_delivery_log (id INT AUTO_INCREMENT NOT NULL, template_key VARCHAR(80) NOT NULL, recipient VARCHAR(254) NOT NULL, subject VARCHAR(255) NOT NULL, version INT NOT NULL, status VARCHAR(30) NOT NULL, error VARCHAR(255) DEFAULT NULL, fallback TINYINT(1) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
    }
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE email_delivery_log');
        $this->addSql('DROP TABLE email_template');
    }
}
