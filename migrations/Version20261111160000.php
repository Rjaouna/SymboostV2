<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261111160000 extends AbstractMigration
{
    public function getDescription(): string { return 'Fige le mode Checkout pour conserver les reprises des anciennes sessions hébergées.'; }
    public function up(Schema $schema): void
    {
        $schema->getTable('order_checkout')->addColumn('ui_mode', 'string', ['length' => 16, 'default' => 'hosted_page']);
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne("SELECT COUNT(*) FROM order_checkout WHERE ui_mode <> 'hosted_page'") > 0,
            'Le mode des paiements intégrés doit être conservé pour leurs reprises et leur historique.');
        $schema->getTable('order_checkout')->dropColumn('ui_mode');
    }
}
