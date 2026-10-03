<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261001123000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the secure multi-step reseller registration workflow and official company fields.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE registration_request (id INT AUTO_INCREMENT NOT NULL, created_user_id INT DEFAULT NULL, email VARCHAR(180) NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', email_verified_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', siret VARCHAR(14) DEFAULT NULL, company_data JSON DEFAULT NULL, status VARCHAR(32) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', completed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_REGISTRATION_TOKEN_HASH (token_hash), INDEX IDX_REGISTRATION_EMAIL_STATUS (email, status), INDEX IDX_REGISTRATION_CREATED_USER (created_user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE registration_request ADD CONSTRAINT FK_REGISTRATION_CREATED_USER FOREIGN KEY (created_user_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE user ADD telephone_fixe VARCHAR(20) DEFAULT NULL, ADD siren VARCHAR(9) DEFAULT NULL, ADD forme_juridique VARCHAR(120) DEFAULT NULL, ADD code_ape_naf VARCHAR(10) DEFAULT NULL, ADD numero_tva_intracommunautaire VARCHAR(30) DEFAULT NULL, ADD code_postal VARCHAR(10) DEFAULT NULL, CHANGE nom_responsable nom_responsable VARCHAR(170) NOT NULL, CHANGE adresse adresse VARCHAR(255) DEFAULT NULL');
        $this->addSql('UPDATE user SET is_verified = 1 WHERE code_client IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE registration_request DROP FOREIGN KEY FK_REGISTRATION_CREATED_USER');
        $this->addSql('DROP TABLE registration_request');
        $this->addSql('ALTER TABLE user DROP telephone_fixe, DROP siren, DROP forme_juridique, DROP code_ape_naf, DROP numero_tva_intracommunautaire, DROP code_postal, CHANGE nom_responsable nom_responsable VARCHAR(50) NOT NULL, CHANGE adresse adresse VARCHAR(50) DEFAULT NULL');
    }
}
