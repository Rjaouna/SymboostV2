<?php

declare(strict_types=1);

namespace App\Monitoring;

use Doctrine\DBAL\Connection;

final class LogRetentionService
{
    public function __construct(private readonly Connection $connection, private readonly MonitoringRepository $monitoring) {}

    /** @return array{activity: int, audit: int, notes: int} */
    public function purge(int $activityDays = 90, int $auditDays = 365, int $batchSize = 1000): array
    {
        if (!$this->monitoring->isReady()) {
            throw new \RuntimeException('Le stockage de supervision n’est pas initialisé.');
        }
        if ($activityDays < 7 || $auditDays < $activityDays || $auditDays > 3650) {
            throw new \InvalidArgumentException('Les durées de conservation doivent être comprises entre 7 et 3650 jours et l’audit doit durer au moins aussi longtemps que l’activité.');
        }
        $batchSize = max(100, min(5000, $batchSize));
        $activityCutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-'.$activityDays.' days')->format('Y-m-d H:i:s');
        $auditCutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-'.$auditDays.' days')->format('Y-m-d H:i:s');

        $activity = $this->deleteInBatches(
            'DELETE FROM monitoring_event WHERE category <> ? AND occurred_at < ? ORDER BY id LIMIT '.$batchSize,
            ['audit', $activityCutoff],
        );
        $audit = $this->deleteInBatches(
            'DELETE FROM monitoring_event WHERE category = ? AND occurred_at < ? ORDER BY id LIMIT '.$batchSize,
            ['audit', $auditCutoff],
        );
        $notes = $this->deleteInBatches(
            'DELETE FROM monitoring_incident_note WHERE created_at < ? ORDER BY id LIMIT '.$batchSize,
            [$auditCutoff],
        );

        return compact('activity', 'audit', 'notes');
    }

    private function deleteInBatches(string $sql, array $parameters): int
    {
        $deleted = 0;
        do {
            $count = $this->connection->executeStatement($sql, $parameters);
            $deleted += $count;
        } while ($count > 0);

        return $deleted;
    }
}
