<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210200000 extends AbstractMigration
{
    public function getDescription(): string { return 'Clôture atomique des visites terrain et conservation du résultat dans le reçu de facturation.'; }
    public function up(Schema $schema): void
    {
        $lock = $schema->createTable('tour_visit_lock');
        $lock->addColumn('id', 'integer');
        $lock->setPrimaryKey(['id']);
        $receipts = $schema->getTable('field_sale_invoice');
        $receipts->addColumn('tour_id', 'integer', ['notnull' => false]);
        $receipts->addColumn('visit_completed', 'boolean', ['default' => false]);
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM field_sale_invoice WHERE tour_id IS NOT NULL') > 0,
            'Le résultat des visites facturées doit être conservé pour les reprises après coupure.');
        $schema->getTable('field_sale_invoice')->dropColumn('tour_id');
        $schema->getTable('field_sale_invoice')->dropColumn('visit_completed');
        $schema->dropTable('tour_visit_lock');
    }
}
