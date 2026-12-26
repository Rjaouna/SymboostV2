<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226190000 extends AbstractMigration
{
    public function getDescription(): string { return 'Modules commerciaux et base tarifaire des nouvelles commandes'; }
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD commercial_modules JSON DEFAULT NULL');
        $this->addSql("ALTER TABLE commande ADD price_basis VARCHAR(12) DEFAULT 'legacy' NOT NULL");
        $this->addSql("ALTER TABLE order_checkout ADD price_basis VARCHAR(12) DEFAULT 'legacy' NOT NULL");
    }
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP commercial_modules');
        $this->addSql('ALTER TABLE commande DROP price_basis');
        $this->addSql('ALTER TABLE order_checkout DROP price_basis');
    }
}
