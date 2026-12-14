<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Archive les dates et les revendeurs concernés par chaque tournée.';
    }

    public function up(Schema $schema): void
    {
        // A previous attempt can leave MySQL's non-transactional DDL partly applied.
        // Inspect the live schema so rerunning this migration can safely complete it.
        $schemaManager = $this->connection->createSchemaManager();
        $tourColumns = array_change_key_case($schemaManager->listTableColumns('tournee'), CASE_LOWER);
        if (!isset($tourColumns['started_at'])) {
            $this->addSql("ALTER TABLE tournee ADD started_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
        }
        if (!isset($tourColumns['closed_at'])) {
            $this->addSql("ALTER TABLE tournee ADD closed_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
        }

        $historyExists = $schemaManager->tablesExist(['tournee_client_history']);
        if (!$historyExists) {
            $this->addSql('CREATE TABLE tournee_client_history (
            id INT AUTO_INCREMENT NOT NULL,
            tournee_id INT NOT NULL,
            client_id INT DEFAULT NULL,
            client_name VARCHAR(170) NOT NULL,
            company_name VARCHAR(50) DEFAULT NULL,
            client_code VARCHAR(50) DEFAULT NULL,
            city VARCHAR(50) DEFAULT NULL,
            visited TINYINT(1) DEFAULT 0 NOT NULL,
            visited_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX UNIQ_TOUR_CLIENT_HIST (tournee_id, client_id),
            INDEX IDX_TOUR_CLIENT_HIST_TOUR (tournee_id),
            INDEX IDX_TOUR_CLIENT_HIST_CLIENT (client_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        }

        $historyForeignKeys = $historyExists ? array_map(
            static fn ($foreignKey): string => strtolower((string) $foreignKey->getName()),
            $schemaManager->listTableForeignKeys('tournee_client_history'),
        ) : [];
        if (!in_array('fk_tour_client_history_tour', $historyForeignKeys, true)) {
            $this->addSql('ALTER TABLE tournee_client_history ADD CONSTRAINT FK_TOUR_CLIENT_HISTORY_TOUR FOREIGN KEY (tournee_id) REFERENCES tournee (id) ON DELETE CASCADE');
        }
        if (!in_array('fk_tour_client_history_client', $historyForeignKeys, true)) {
            $this->addSql('ALTER TABLE tournee_client_history ADD CONSTRAINT FK_TOUR_CLIENT_HISTORY_CLIENT FOREIGN KEY (client_id) REFERENCES user (id) ON DELETE SET NULL');
        }

        // Existing assignments can be copied exactly, including their visit state.
        $this->addSql(<<<'SQL'
INSERT INTO tournee_client_history
    (tournee_id, client_id, client_name, company_name, client_code, city, visited, visited_at, recorded_at)
SELECT t.id, u.id, COALESCE(NULLIF(u.nom_societe, ''), u.nom_responsable), u.nom_societe, u.code_client, u.ville,
       CASE WHEN u.delivered = 1 THEN 1 ELSE 0 END,
       CASE WHEN u.delivered = 1 THEN u.last_visite ELSE NULL END,
       CURRENT_TIMESTAMP
FROM tournee t
INNER JOIN user u ON u.tournee_id = t.id
WHERE u.type = 'Revendeur'
  AND NOT EXISTS (
      SELECT 1 FROM tournee_client_history existing
      WHERE existing.tournee_id = t.id AND existing.client_id = u.id
  )
SQL);

        // For older closed tours, retain clients that can still be proven from their field sales.
        $this->addSql(<<<'SQL'
INSERT INTO tournee_client_history
    (tournee_id, client_id, client_name, company_name, client_code, city, visited, visited_at, recorded_at)
SELECT o.field_tour_id, u.id, COALESCE(NULLIF(u.nom_societe, ''), u.nom_responsable), u.nom_societe, u.code_client, u.ville,
       1, MAX(o.created_at), CURRENT_TIMESTAMP
FROM commande o
INNER JOIN user u ON u.id = o.user_id
WHERE o.field_tour_id IS NOT NULL AND o.canal_vente = 'terrain' AND u.type = 'Revendeur'
  AND NOT EXISTS (
      SELECT 1 FROM tournee_client_history existing
      WHERE existing.tournee_id = o.field_tour_id AND existing.client_id = u.id
  )
GROUP BY o.field_tour_id, u.id, u.nom_responsable, u.nom_societe, u.code_client, u.ville
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tournee_client_history') > 0
                || (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tournee WHERE started_at IS NOT NULL OR closed_at IS NOT NULL') > 0,
            'L’historique des tournées doit être exporté avant de supprimer ses dates ou ses clients archivés.',
        );

        $this->addSql('DROP TABLE tournee_client_history');
        $this->addSql('ALTER TABLE tournee DROP started_at, DROP closed_at');
    }
}
