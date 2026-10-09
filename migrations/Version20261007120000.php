<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261007120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add immutable, concurrent-safe invoice numbering and configurable PDF filenames.';
    }

    public function up(Schema $schema): void
    {
        $schemaManager = $this->connection->createSchemaManager();
        $configColumns = $schemaManager->listTableColumns('syma_business_config');
        $configColumns = array_change_key_case($configColumns, CASE_LOWER);

        $missingConfigColumns = [
            'prefixe_facture' => "ADD prefixe_facture VARCHAR(16) NOT NULL DEFAULT 'SB'",
            'prefixe_avoir' => "ADD prefixe_avoir VARCHAR(16) NOT NULL DEFAULT 'AV'",
            'format_date_facture' => "ADD format_date_facture VARCHAR(16) NOT NULL DEFAULT 'DDMMYYYY'",
            'longueur_compteur_facture' => 'ADD longueur_compteur_facture INT NOT NULL DEFAULT 3',
            'format_nom_fichier_facture' => "ADD format_nom_fichier_facture VARCHAR(120) NOT NULL DEFAULT '{type}_{reference}_{client}'",
        ];
        $missingConfigColumns = array_diff_key($missingConfigColumns, $configColumns);

        if ([] !== $missingConfigColumns) {
            $this->addSql('ALTER TABLE syma_business_config ' . implode(', ', $missingConfigColumns));
        }

        $factureColumns = $schemaManager->listTableColumns('facture');
        $numeroFacture = $factureColumns['numero_facture'] ?? null;
        if (null !== $numeroFacture && $numeroFacture->getLength() !== 64) {
            $this->addSql('ALTER TABLE facture MODIFY numero_facture VARCHAR(64) NOT NULL');
        }

        $invoiceIndexes = array_change_key_case($schemaManager->listTableIndexes('facture'), CASE_LOWER);
        if (!isset($invoiceIndexes['uniq_facture_numero_facture'])) {
            $duplicates = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM (SELECT numero_facture FROM facture GROUP BY numero_facture HAVING COUNT(*) > 1) duplicates');
            $this->abortIf($duplicates > 0, 'Des numéros de facture dupliqués existent : la migration ne peut pas garantir leur intégrité.');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_FACTURE_NUMERO_FACTURE ON facture (numero_facture)');
        }

        if (!$schemaManager->tablesExist(['invoice_number_sequence'])) {
            $this->addSql('CREATE TABLE invoice_number_sequence (id INT AUTO_INCREMENT NOT NULL, document_type VARCHAR(16) NOT NULL, invoice_date DATE NOT NULL, counter_value INT NOT NULL, UNIQUE INDEX UNIQ_INVOICE_NUMBER_SEQUENCE (document_type, invoice_date), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(true, 'Cette migration protège des numéros sensibles déjà attribués et ne doit pas être annulée.');
    }
}
