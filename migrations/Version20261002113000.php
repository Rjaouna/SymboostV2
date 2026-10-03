<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261002113000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add configurable chapelet code formats and extend stored code length.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE chapelet_code_format (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(80) NOT NULL, prefixe VARCHAR(12) NOT NULL, nombre_chiffres INT NOT NULL, actif TINYINT(1) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_CHAPELET_CODE_FORMAT_PREFIXE (prefixe), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE chapelet CHANGE code_chapelet code_chapelet VARCHAR(64) NOT NULL');
        $this->addSql("INSERT INTO chapelet_code_format (nom, prefixe, nombre_chiffres, actif, created_at, updated_at) VALUES ('Syma', 'SBL', 11, 1, NOW(), NOW())");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chapelet CHANGE code_chapelet code_chapelet VARCHAR(14) NOT NULL');
        $this->addSql('DROP TABLE chapelet_code_format');
    }
}
