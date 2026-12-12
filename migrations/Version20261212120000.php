<?php

declare(strict_types=1);
namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212120000 extends AbstractMigration
{
    public function getDescription(): string { return 'Sérialise la gestion des tournées et ajoute une adresse de livraison en texte libre sans modifier les anciennes adresses.'; }
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('tour_planning_lock');
        $table->addColumn('id', 'integer'); $table->setPrimaryKey(['id']);
        $schema->getTable('shipping_address')->addColumn('full_address', 'text', ['notnull' => false]);
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM shipping_address WHERE full_address IS NOT NULL') > 0, 'Des adresses de livraison en texte libre doivent être conservées.');
        $schema->dropTable('tour_planning_lock');
        $schema->getTable('shipping_address')->dropColumn('full_address');
    }
}
