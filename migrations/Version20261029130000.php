<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029130000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add an optional custom visual to SIM types; existing types use bundled product artwork.'; }
    public function up(Schema $schema): void { $schema->getTable('sim_type')->addColumn('image_filename', 'string', ['length' => 64, 'notnull' => false]); }
    public function down(Schema $schema): void { $schema->getTable('sim_type')->dropColumn('image_filename'); }
}
