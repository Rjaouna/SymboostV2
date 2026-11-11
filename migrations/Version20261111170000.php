<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261111170000 extends AbstractMigration
{
    public function getDescription(): string { return 'Fige l’adresse du revendeur utilisée pour préremplir son paiement Stripe.'; }
    public function up(Schema $schema): void
    {
        // Existing requests must remain unchanged when replayed with their idempotency key.
        $schema->getTable('order_checkout')->addColumn('customer_email', 'string', ['length' => 180, 'notnull' => false]);
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM order_checkout WHERE customer_email IS NOT NULL') > 0,
            'L’adresse des tentatives de paiement doit être conservée pour leurs reprises.');
        $schema->getTable('order_checkout')->dropColumn('customer_email');
    }
}
