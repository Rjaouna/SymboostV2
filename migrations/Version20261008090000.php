<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261008090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store an explicit sales channel on new orders for reliable invoice eligibility.';
    }

    public function up(Schema $schema): void
    {
        $schemaManager = $this->connection->createSchemaManager();
        $columns = array_change_key_case($schemaManager->listTableColumns('commande'), CASE_LOWER);

        if (!isset($columns['canal_vente'])) {
            $this->addSql("ALTER TABLE commande ADD canal_vente VARCHAR(20) NOT NULL DEFAULT 'comptoir'");
        }

        $indexes = array_change_key_case($schemaManager->listTableIndexes('commande'), CASE_LOWER);
        if (!isset($indexes['idx_commande_invoice_eligibility'])) {
            $this->addSql('CREATE INDEX IDX_COMMANDE_INVOICE_ELIGIBILITY ON commande (canal_vente, factured, created_at)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_COMMANDE_INVOICE_ELIGIBILITY ON commande');
        $this->addSql('ALTER TABLE commande DROP canal_vente');
    }
}
