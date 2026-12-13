<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée le journal centralisé des événements et incidents de supervision.';
    }

    public function up(Schema $schema): void
    {
        $events = $schema->createTable('monitoring_event');
        $events->addColumn('id', 'integer', ['autoincrement' => true]);
        $events->addColumn('event_uuid', 'string', ['length' => 36]);
        $events->addColumn('occurred_at', 'datetime');
        $events->addColumn('received_at', 'datetime');
        $events->addColumn('category', 'string', ['length' => 32]);
        $events->addColumn('severity', 'string', ['length' => 16]);
        $events->addColumn('code', 'string', ['length' => 100]);
        $events->addColumn('title', 'string', ['length' => 180]);
        $events->addColumn('description', 'text', ['notnull' => false]);
        $events->addColumn('user_id', 'integer', ['notnull' => false]);
        $events->addColumn('user_name', 'string', ['length' => 170, 'notnull' => false]);
        $events->addColumn('user_roles', 'json', ['notnull' => false]);
        $events->addColumn('session_hash', 'string', ['length' => 64, 'notnull' => false]);
        $events->addColumn('route', 'string', ['length' => 180, 'notnull' => false]);
        $events->addColumn('url', 'string', ['length' => 500, 'notnull' => false]);
        $events->addColumn('method', 'string', ['length' => 10, 'notnull' => false]);
        $events->addColumn('http_status', 'smallint', ['notnull' => false]);
        $events->addColumn('module', 'string', ['length' => 100, 'notnull' => false]);
        $events->addColumn('entity_type', 'string', ['length' => 100, 'notnull' => false]);
        $events->addColumn('entity_id', 'string', ['length' => 100, 'notnull' => false]);
        $events->addColumn('user_agent', 'string', ['length' => 255, 'notnull' => false]);
        $events->addColumn('duration_ms', 'integer', ['notnull' => false]);
        $events->addColumn('downtime_duration_ms', 'integer', ['notnull' => false]);
        $events->addColumn('source', 'string', ['length' => 16]);
        $events->addColumn('correlation_id', 'string', ['length' => 36, 'notnull' => false]);
        $events->addColumn('metadata', 'json', ['notnull' => false]);
        $events->addColumn('technical_details', 'text', ['notnull' => false]);
        $events->addColumn('incident_signature', 'string', ['length' => 64, 'notnull' => false]);
        $events->addColumn('incident_status', 'string', ['length' => 20, 'notnull' => false]);
        $events->addColumn('resolved_at', 'datetime', ['notnull' => false]);
        $events->addColumn('resolved_by_id', 'integer', ['notnull' => false]);
        $events->setPrimaryKey(['id']);
        $events->addUniqueIndex(['event_uuid'], 'UNIQ_MONITOR_EVENT_UUID');
        $events->addIndex(['occurred_at'], 'IDX_MONITOR_OCCURRED');
        $events->addIndex(['category', 'severity', 'occurred_at'], 'IDX_MONITOR_CATEGORY_SEVERITY');
        $events->addIndex(['user_id', 'occurred_at'], 'IDX_MONITOR_USER_OCCURRED');
        $events->addIndex(['route', 'occurred_at'], 'IDX_MONITOR_ROUTE_OCCURRED');
        $events->addIndex(['correlation_id'], 'IDX_MONITOR_CORRELATION');
        $events->addIndex(['incident_signature', 'incident_status'], 'IDX_MONITOR_INCIDENT');

        $notes = $schema->createTable('monitoring_incident_note');
        $notes->addColumn('id', 'integer', ['autoincrement' => true]);
        $notes->addColumn('incident_signature', 'string', ['length' => 64]);
        $notes->addColumn('author_id', 'integer', ['notnull' => false]);
        $notes->addColumn('author_name', 'string', ['length' => 170, 'notnull' => false]);
        $notes->addColumn('note', 'text');
        $notes->addColumn('created_at', 'datetime');
        $notes->setPrimaryKey(['id']);
        $notes->addIndex(['incident_signature', 'created_at'], 'IDX_MONITOR_NOTE_INCIDENT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            $this->connection->createSchemaManager()->tablesExist(['monitoring_event'])
                && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM monitoring_event') > 0,
            'Le journal de supervision contient des événements qui doivent être conservés.'
        );
        $this->abortIf(
            $this->connection->createSchemaManager()->tablesExist(['monitoring_incident_note'])
                && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM monitoring_incident_note') > 0,
            'Le journal contient des notes d’incident qui doivent être conservées.'
        );

        $schema->dropTable('monitoring_incident_note');
        $schema->dropTable('monitoring_event');
    }
}
