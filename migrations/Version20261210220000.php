<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210220000 extends AbstractMigration
{
    public function getDescription(): string { return 'Fige la valeur HT des remises de 100 % sur les nouvelles lignes offertes, sans recalculer les factures émises.'; }
    public function up(Schema $schema): void
    {
        $schema->getTable('ligne_facture')->addColumn('offered_discount_ht_cents', 'bigint', ['default' => 0]);
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ligne_facture WHERE offered_discount_ht_cents <> 0') > 0,
            'La valeur des remises des factures émises doit être conservée.');
        $schema->getTable('ligne_facture')->dropColumn('offered_discount_ht_cents');
    }
}
