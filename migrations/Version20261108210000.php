<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261108210000 extends AbstractMigration
{
    public function getDescription(): string { return 'Suivi individuel et annulation des bonus ; unicité des seuils tarifaires par type pour les tournées.'; }

    public function up(Schema $schema): void
    {
        $duplicates = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM (SELECT type_carte_id, limite FROM limitation WHERE type_carte_id IS NOT NULL GROUP BY type_carte_id, limite HAVING COUNT(*) > 1) duplicates');
        $this->abortIf($duplicates > 0, 'Des seuils tarifaires sont en double. Vérifiez les prix à conserver avant de relancer la migration.');
        $bonus = $schema->getTable('bonus');
        // Unknown history must never be declared unused merely from the current wallet balance.
        $bonus->addColumn('consumed_cents', 'integer', ['notnull' => false]);
        $bonus->addColumn('cancelled_at', 'datetime_immutable', ['notnull' => false]);
        $bonus->addColumn('cancelled_by_id', 'integer', ['notnull' => false]);
        $bonus->addIndex(['cancelled_by_id']);
        $bonus->addForeignKeyConstraint('user', ['cancelled_by_id'], ['id'], ['onDelete' => 'SET NULL']);
        $schema->getTable('limitation')->addUniqueIndex(['type_carte_id', 'limite'], 'limitation_type_threshold_unique');
    }

    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Le suivi des consommations et annulations doit être conservé.'); }
}
