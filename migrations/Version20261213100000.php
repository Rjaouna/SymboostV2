<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute l’annulation auditée des ventes terrain et la version de réinitialisation des compteurs tarifaires.';
    }

    public function up(Schema $schema): void
    {
        $orders = $schema->getTable('commande');
        $orders->addColumn('field_cancelled_at', 'datetime', ['notnull' => false, 'comment' => '(DC2Type:datetime_immutable)']);
        $orders->addColumn('field_cancelled_by_id', 'integer', ['notnull' => false]);
        $orders->addColumn('field_counter_generation', 'integer', ['notnull' => false]);
        $orders->addForeignKeyConstraint('user', ['field_cancelled_by_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $orders->addIndex(['status', 'field_cancelled_at'], 'IDX_ORDER_FIELD_CANCELLATION');

        $schema->getTable('usage')->addColumn('counter_generation', 'integer', ['notnull' => true, 'default' => 0]);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM commande WHERE field_cancelled_at IS NOT NULL') > 0,
            'L’historique des annulations de ventes terrain doit être conservé.');
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM commande WHERE field_counter_generation IS NOT NULL') > 0
            || (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `usage` WHERE counter_generation <> 0') > 0,
            'Les générations des compteurs tarifaires doivent être conservées tant que des ventes existent.');

        $orders = $schema->getTable('commande');
        foreach ($orders->getForeignKeys() as $key) {
            if ($key->getLocalColumns() === ['field_cancelled_by_id']) {
                $orders->removeForeignKey($key->getName());
            }
        }
        $orders->dropIndex('IDX_ORDER_FIELD_CANCELLATION');
        foreach (['field_cancelled_at', 'field_cancelled_by_id', 'field_counter_generation'] as $column) {
            $orders->dropColumn($column);
        }
        $schema->getTable('usage')->dropColumn('counter_generation');
    }
}
