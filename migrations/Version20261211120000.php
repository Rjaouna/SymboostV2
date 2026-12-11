<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conserve les paliers tarifaires réellement appliqués lors des nouveaux scans terrain.';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('commande')->addColumn('field_tariff', 'json', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM commande WHERE field_tariff IS NOT NULL') > 0,
            'Les tarifs déjà appliqués aux ventes doivent être conservés.');
        $schema->getTable('commande')->dropColumn('field_tariff');
    }
}
