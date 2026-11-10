<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261108200000 extends AbstractMigration
{
    public function getDescription(): string { return 'Aligne la longueur du motif des bonus sur la validation du formulaire (255 caractères).'; }
    public function up(Schema $schema): void { $schema->getTable('bonus')->modifyColumn('motif', ['length' => 255]); }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Réduire le motif tronquerait les informations existantes.'); }
}
