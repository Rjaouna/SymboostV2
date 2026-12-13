<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use App\Monitoring\AppEventLogger;
use App\Monitoring\LogSanitizer;
use App\Monitoring\MonitoringRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use PHPUnit\Framework\TestCase;

final class AppEventLoggerTest extends TestCase
{
    private function connection(bool $withTable = true): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        if ($withTable) {
            $connection->executeStatement(<<<'SQL'
                CREATE TABLE monitoring_event (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_uuid VARCHAR(36) NOT NULL UNIQUE,
                    occurred_at DATETIME NOT NULL,
                    received_at DATETIME NOT NULL,
                    category VARCHAR(32) NOT NULL,
                    severity VARCHAR(16) NOT NULL,
                    code VARCHAR(100) NOT NULL,
                    title VARCHAR(180) NOT NULL,
                    description TEXT NULL,
                    user_id INTEGER NULL,
                    user_name VARCHAR(170) NULL,
                    user_roles TEXT NULL,
                    session_hash VARCHAR(64) NULL,
                    route VARCHAR(180) NULL,
                    url VARCHAR(500) NULL,
                    method VARCHAR(10) NULL,
                    http_status SMALLINT NULL,
                    module VARCHAR(100) NULL,
                    entity_type VARCHAR(100) NULL,
                    entity_id VARCHAR(100) NULL,
                    user_agent VARCHAR(255) NULL,
                    duration_ms INTEGER NULL,
                    downtime_duration_ms INTEGER NULL,
                    source VARCHAR(16) NOT NULL,
                    correlation_id VARCHAR(36) NULL,
                    metadata TEXT NULL,
                    technical_details TEXT NULL,
                    incident_signature VARCHAR(64) NULL,
                    incident_status VARCHAR(20) NULL,
                    resolved_at DATETIME NULL,
                    resolved_by_id INTEGER NULL
                )
                SQL);
            $connection->executeStatement('CREATE TABLE monitoring_incident_note (id INTEGER PRIMARY KEY AUTOINCREMENT, incident_signature VARCHAR(64) NOT NULL, author_id INTEGER NULL, author_name VARCHAR(170) NULL, note TEXT NOT NULL, created_at DATETIME NOT NULL)');
            $connection->executeStatement('CREATE TABLE monitoring_setting (name VARCHAR(64) PRIMARY KEY, value VARCHAR(16) NOT NULL, updated_at DATETIME NOT NULL)');
        }

        return $connection;
    }

    private function logger(Connection $connection): AppEventLogger
    {
        $container = new ContainerBuilder();
        $container->set('security.token_storage', new TokenStorage());

        return new AppEventLogger(
            $connection,
            new Security($container),
            new RequestStack(),
            new LogSanitizer(),
            new NullLogger(),
            'monitoring-test-secret',
        );
    }

    public function testDuplicateDeliveryIsIdempotentAndNewOccurrenceReopensIncident(): void
    {
        $connection = $this->connection();
        $logger = $this->logger($connection);
        $event = [
            'event_uuid' => '11111111-1111-4111-8111-111111111111',
            'code' => 'http_500',
            'category' => 'error',
            'severity' => 'ERROR',
            'title' => 'Erreur HTTP 500',
            'source' => 'backend',
            'metadata' => ['ratio' => NAN],
        ];

        self::assertSame($event['event_uuid'], $logger->record($event));
        self::assertSame($event['event_uuid'], $logger->record($event));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM monitoring_event'));
        self::assertSame('{"ratio":null}', $connection->fetchOne('SELECT metadata FROM monitoring_event'));

        $connection->executeStatement('UPDATE monitoring_event SET incident_status = ?, resolved_at = CURRENT_TIMESTAMP WHERE event_uuid = ?', ['resolved', $event['event_uuid']]);
        $next = [...$event, 'event_uuid' => '22222222-2222-4222-8222-222222222222'];
        self::assertSame($next['event_uuid'], $logger->record($next));
        self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM monitoring_event'));
        self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM monitoring_event WHERE incident_status = ?', ['open']));
    }

    public function testUnavailableStorageDoesNotThrowIntoCallingBusinessCode(): void
    {
        $logger = $this->logger($this->connection(false));

        self::assertNull($logger->record([
            'code' => 'database_exception',
            'category' => 'database',
            'severity' => 'CRITICAL',
            'title' => 'Erreur de base de données',
        ]));
    }

    public function testIncidentSummaryLinksToTheMostRecentEventNotTheLargestUuid(): void
    {
        $connection = $this->connection();
        $logger = $this->logger($connection);
        $event = [
            'code' => 'http_500',
            'category' => 'error',
            'severity' => 'ERROR',
            'title' => 'Erreur HTTP 500',
            'source' => 'backend',
        ];
        $logger->record([...$event, 'event_uuid' => 'ffffffff-ffff-4fff-8fff-ffffffffffff', 'occurred_at' => new \DateTimeImmutable('2026-01-01T10:00:00Z')]);
        $logger->record([...$event, 'event_uuid' => '11111111-1111-4111-8111-111111111111', 'occurred_at' => new \DateTimeImmutable('2026-01-01T11:00:00Z')]);

        $incidents = (new MonitoringRepository($connection))->incidents();

        self::assertCount(1, $incidents);
        self::assertSame('11111111-1111-4111-8111-111111111111', $incidents[0]['latest_event']);
        self::assertSame('2', (string) $incidents[0]['occurrences']);
    }

    public function testMonitoringSettingsCanBeUpdatedRepeatedlyAndValidateRetentionOrder(): void
    {
        $connection = $this->connection();
        $repository = new MonitoringRepository($connection);
        self::assertSame(90, $repository->settings()['retention_activity_days']);

        $repository->saveSettings(['alert_critical' => 3, 'retention_activity_days' => 120, 'retention_audit_days' => 365]);
        $repository->saveSettings(['alert_critical' => 3, 'retention_activity_days' => 120, 'retention_audit_days' => 365]);

        self::assertSame(3, $repository->settings()['alert_critical']);
        self::assertSame(120, $repository->settings()['retention_activity_days']);
        self::assertSame(9, (int) $connection->fetchOne('SELECT COUNT(*) FROM monitoring_setting'));
        $this->expectException(\InvalidArgumentException::class);
        $repository->saveSettings(['retention_activity_days' => 500, 'retention_audit_days' => 365]);
    }
}
