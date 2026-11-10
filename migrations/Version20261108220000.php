<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261108220000 extends AbstractMigration
{
    public function getDescription(): string { return 'Lie les types de cartes aux formats de chapelets, sans réinterpréter les opérateurs ou stocks ambigus.'; }

    public function up(Schema $schema): void
    {
        $types = $schema->getTable('sim_type');
        $types->addColumn('chapelet_code_format_id', 'integer', ['notnull' => false]);
        $types->addIndex(['chapelet_code_format_id']);
        $types->addForeignKeyConstraint('chapelet_code_format', ['chapelet_code_format_id'], ['id'], ['onDelete' => 'RESTRICT']);
    }

    public function postUp(Schema $schema): void
    {
        $formats = $this->connection->fetchAllAssociative('SELECT id, nom, prefixe, nombre_chiffres FROM chapelet_code_format');
        foreach ($this->connection->fetchAllAssociative('SELECT id, operator FROM sim_type WHERE chapelet_code_format_id IS NULL') as $type) {
            $label = mb_strtolower(trim((string) $type['operator']));
            $codes = $this->connection->fetchFirstColumn('SELECT code_chapelet FROM chapelet WHERE type_cartes_id = ?', [$type['id']]);
            $candidates = array_filter($formats, static function (array $format) use ($label, $codes): bool {
                if ($label !== '' && $label !== mb_strtolower(trim($format['nom']))) return false;
                if ($label === '' && $codes === []) return false;
                $pattern = sprintf('/^%s[0-9]{%d}$/D', preg_quote($format['prefixe'], '/'), $format['nombre_chiffres']);
                foreach ($codes as $code) {
                    $normalized = strtoupper((string) preg_replace('/\s+/', '', trim($code)));
                    if (preg_match($pattern, $normalized) !== 1) return false;
                }
                return true;
            });
            if (count($candidates) === 1) $this->connection->update('sim_type', ['chapelet_code_format_id' => reset($candidates)['id']], ['id' => $type['id']]);
        }
    }

    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Les liaisons de format doivent être conservées.'); }
}
