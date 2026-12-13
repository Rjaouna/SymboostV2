<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les réglages administrables du centre de supervision.';
    }

    public function up(Schema $schema): void
    {
        $settings = $schema->createTable('monitoring_setting');
        $settings->addColumn('name', 'string', ['length' => 64]);
        $settings->addColumn('value', 'string', ['length' => 16]);
        $settings->addColumn('updated_at', 'datetime');
        $settings->setPrimaryKey(['name']);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            $this->connection->createSchemaManager()->tablesExist(['monitoring_setting'])
                && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM monitoring_setting') > 0,
            'Les réglages de supervision doivent être exportés avant de supprimer la table.',
        );

        $schema->dropTable('monitoring_setting');
    }
}
