<?php

declare(strict_types=1);

namespace App\Monitoring;

use Doctrine\DBAL\Connection;

final class MonitoringRepository
{
    private const DEFAULT_SETTINGS = [
        'alert_window_minutes' => 5,
        'alert_critical' => 1,
        'alert_http_5xx' => 5,
        'alert_login_failures' => 10,
        'alert_database_errors' => 1,
        'alert_slow_requests' => 10,
        'alert_cooldown_minutes' => 15,
        'retention_activity_days' => 90,
        'retention_audit_days' => 365,
    ];

    public function __construct(private readonly Connection $connection) {}

    public function isReady(): bool
    {
        try {
            return $this->connection->createSchemaManager()->tablesExist(['monitoring_event', 'monitoring_incident_note', 'monitoring_setting']);
        } catch (\Throwable) {
            return false;
        }
    }

    public function settings(): array
    {
        $settings = self::DEFAULT_SETTINGS;
        foreach ($this->connection->fetchAllAssociative('SELECT name, value FROM monitoring_setting') as $row) {
            if (array_key_exists($row['name'], $settings) && ctype_digit((string) $row['value'])) {
                $settings[$row['name']] = (int) $row['value'];
            }
        }

        return $settings;
    }

    public function saveSettings(array $values): void
    {
        $settings = $this->settings();
        foreach (self::DEFAULT_SETTINGS as $key => $_default) {
            if (isset($values[$key])) {
                if (!is_int($values[$key])) {
                    throw new \InvalidArgumentException('Une valeur de configuration est invalide.');
                }
                $settings[$key] = $values[$key];
            }
        }
        foreach ([
            'alert_window_minutes' => [1, 1440],
            'alert_critical' => [0, 100000],
            'alert_http_5xx' => [0, 100000],
            'alert_login_failures' => [0, 100000],
            'alert_database_errors' => [0, 100000],
            'alert_slow_requests' => [0, 100000],
            'alert_cooldown_minutes' => [1, 1440],
            'retention_activity_days' => [7, 3650],
            'retention_audit_days' => [7, 3650],
        ] as $key => [$min, $max]) {
            if ($settings[$key] < $min || $settings[$key] > $max) {
                throw new \InvalidArgumentException('Vérifiez les seuils et les durées de conservation.');
            }
        }
        if ($settings['retention_audit_days'] < $settings['retention_activity_days']) {
            throw new \InvalidArgumentException('La conservation de l’audit doit être au moins égale à celle des autres événements.');
        }

        $this->connection->transactional(function (Connection $connection) use ($settings): void {
            foreach ($settings as $key => $value) {
                if ($connection->fetchOne('SELECT 1 FROM monitoring_setting WHERE name = ?', [$key])) {
                    $connection->executeStatement(
                        'UPDATE monitoring_setting SET value = ?, updated_at = ? WHERE name = ?',
                        [(string) $value, gmdate('Y-m-d H:i:s'), $key],
                    );
                } else {
                    $connection->insert('monitoring_setting', [
                        'name' => $key,
                        'value' => (string) $value,
                        'updated_at' => gmdate('Y-m-d H:i:s'),
                    ]);
                }
            }
        });
    }

    public function dashboard(): array
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $dayAgo = $now->modify('-24 hours')->format('Y-m-d H:i:s');
        $fifteenMinutesAgo = $now->modify('-15 minutes')->format('Y-m-d H:i:s');
        $stats = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS events_total,
                    SUM(CASE WHEN severity IN (\'ERROR\', \'CRITICAL\') THEN 1 ELSE 0 END) AS errors_total,
                    SUM(CASE WHEN category = \'network\' THEN 1 ELSE 0 END) AS network_total,
                    COUNT(DISTINCT CASE WHEN occurred_at >= ? THEN COALESCE(CAST(user_id AS CHAR), session_hash) END) AS active_users,
                    AVG(CASE WHEN duration_ms IS NOT NULL THEN duration_ms END) AS average_duration,
                    SUM(CASE WHEN incident_status = \'open\' THEN 1 ELSE 0 END) AS open_events
               FROM monitoring_event WHERE occurred_at >= ?',
            [$fifteenMinutesAgo, $dayAgo],
        ) ?: [];

        $unresolved = (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT incident_signature) FROM monitoring_event WHERE incident_status IN (?, ?)',
            ['open', 'in_progress'],
        );
        $stats['open_incidents'] = $unresolved;
        $stats['critical_incidents'] = (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT incident_signature) FROM monitoring_event WHERE severity = ? AND incident_status IN (?, ?)',
            ['CRITICAL', 'open', 'in_progress'],
        );
        $stats['error_rate'] = (int) ($stats['events_total'] ?? 0) > 0
            ? round(((int) ($stats['errors_total'] ?? 0) / (int) $stats['events_total']) * 100, 1)
            : 0.0;
        $stats['average_duration'] = (int) round((float) ($stats['average_duration'] ?? 0));

        $trends = $this->connection->fetchAllAssociative(
            'SELECT DATE_FORMAT(occurred_at, \'%Y-%m-%d %H:00:00\') AS hour_bucket,
                    SUM(CASE WHEN severity IN (\'ERROR\', \'CRITICAL\') THEN 1 ELSE 0 END) AS errors,
                    SUM(CASE WHEN category = \'network\' THEN 1 ELSE 0 END) AS network,
                    COUNT(*) AS total
               FROM monitoring_event WHERE occurred_at >= ? GROUP BY hour_bucket ORDER BY hour_bucket ASC',
            [$dayAgo],
        );
        $trendByHour = [];
        foreach ($trends as $trend) {
            $trendByHour[$trend['hour_bucket']] = $trend;
        }
        $trendRows = [];
        $start = $now->setTime((int) $now->format('H'), 0)->modify('-23 hours');
        for ($i = 0; $i < 24; ++$i) {
            $hour = $start->modify('+'.$i.' hours');
            $key = $hour->format('Y-m-d H:00:00');
            $trendRows[] = [
                'label' => $hour->format('H:i'),
                'total' => (int) ($trendByHour[$key]['total'] ?? 0),
                'errors' => (int) ($trendByHour[$key]['errors'] ?? 0),
                'network' => (int) ($trendByHour[$key]['network'] ?? 0),
            ];
        }

        $categories = $this->connection->fetchAllAssociative(
            'SELECT category, COUNT(*) AS total FROM monitoring_event WHERE occurred_at >= ? GROUP BY category ORDER BY total DESC',
            [$dayAgo],
        );
        $topRoutes = $this->connection->fetchAllAssociative(
            'SELECT COALESCE(route, url, \'(sans route)\') AS route, COUNT(*) AS total
               FROM monitoring_event WHERE occurred_at >= ? AND severity IN (\'ERROR\', \'CRITICAL\')
               GROUP BY route, url ORDER BY total DESC LIMIT 5',
            [$dayAgo],
        );

        return [
            'stats' => $stats,
            'trend' => $trendRows,
            'categories' => $categories,
            'top_routes' => $topRoutes,
            'incidents' => $this->incidents(8),
        ];
    }

    public function events(array $filters, int $page = 1, int $limit = 50): array
    {
        $where = [];
        $params = [];
        foreach (['category', 'severity', 'source', 'incident_status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '' && $filters[$field] !== 'all') {
                $column = $field === 'incident_status' ? 'incident_status' : $field;
                $where[] = $column.' = ?';
                $params[] = $filters[$field];
            }
        }
        foreach (['module' => 'module = ?', 'route' => 'route LIKE ?'] as $field => $condition) {
            if (!empty($filters[$field])) {
                $where[] = $condition;
                $params[] = $field === 'route' ? '%'.$filters[$field].'%' : $filters[$field];
            }
        }
        if (isset($filters['http_status']) && (int) $filters['http_status'] >= 100) {
            $where[] = 'http_status = ?';
            $params[] = (int) $filters['http_status'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(title LIKE ? OR description LIKE ? OR code LIKE ? OR user_name LIKE ? OR route LIKE ? OR url LIKE ? OR correlation_id LIKE ? OR entity_id LIKE ?)';
            $like = '%'.$filters['search'].'%';
            array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
        }
        if (isset($filters['user_id']) && (int) $filters['user_id'] > 0) {
            $where[] = 'user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (isset($filters['session_hash']) && preg_match('/^[a-f0-9]{64}$/', (string) $filters['session_hash'])) {
            $where[] = 'session_hash = ?';
            $params[] = $filters['session_hash'];
        }
        foreach (['from' => 'occurred_at >= ?', 'to' => 'occurred_at <= ?'] as $key => $condition) {
            if (!empty($filters[$key])) {
                $where[] = $condition;
                $params[] = $filters[$key];
            }
        }
        $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM monitoring_event'.$whereSql, $params);
        $limit = max(1, min(100, $limit));
        $page = max(1, min(max(1, (int) ceil($total / $limit)), $page));
        $sortColumns = [
            'date' => 'occurred_at',
            'severity' => "FIELD(severity, 'DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL')",
            'category' => 'category',
            'event' => 'title',
            'user' => 'user_name',
            'module' => 'module',
            'duration' => 'duration_ms',
            'status' => 'incident_status',
        ];
        $sort = $sortColumns[$filters['sort'] ?? 'date'] ?? 'occurred_at';
        $direction = ($filters['direction'] ?? '') === 'asc' ? 'ASC' : 'DESC';
        $items = $this->connection->fetchAllAssociative(
            'SELECT id, event_uuid, occurred_at, received_at, category, severity, code, title, description,
                    user_id, user_name, route, url, method, http_status, module, duration_ms, source,
                    downtime_duration_ms, correlation_id, incident_signature, incident_status
               FROM monitoring_event'.$whereSql.' ORDER BY '.$sort.' '.$direction.', occurred_at DESC, id DESC LIMIT '.$limit.' OFFSET '.(($page - 1) * $limit),
            $params,
        );

        return ['items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit, 'pages' => max(1, (int) ceil($total / $limit))];
    }

    public function event(string $uuid): ?array
    {
        $event = $this->connection->fetchAssociative('SELECT * FROM monitoring_event WHERE event_uuid = ?', [$uuid]);
        if (!$event) {
            return null;
        }
        $event['metadata'] = $this->decode($event['metadata'] ?? null);
        $event['user_roles'] = $this->decode($event['user_roles'] ?? null);
        $event['notes'] = $event['incident_signature'] ? $this->notes($event['incident_signature']) : [];
        if ($event['incident_signature']) {
            $event['related'] = $this->connection->fetchAllAssociative(
                'SELECT event_uuid, occurred_at, severity, title, route, http_status
                   FROM monitoring_event WHERE incident_signature = ? ORDER BY occurred_at DESC LIMIT 30',
                [$event['incident_signature']],
            );
        } elseif ($event['correlation_id']) {
            $event['related'] = $this->connection->fetchAllAssociative(
                'SELECT event_uuid, occurred_at, severity, title, route, http_status
                   FROM monitoring_event WHERE correlation_id = ? AND event_uuid <> ? ORDER BY occurred_at DESC LIMIT 30',
                [$event['correlation_id'], $uuid],
            );
        } else {
            $event['related'] = [];
        }

        return $event;
    }

    public function incidents(int $limit = 100): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT e.incident_signature, MAX(e.incident_status) AS status,
                    CASE MAX(CASE e.severity WHEN \'CRITICAL\' THEN 5 WHEN \'ERROR\' THEN 4 WHEN \'WARNING\' THEN 3 WHEN \'NOTICE\' THEN 2 WHEN \'INFO\' THEN 1 ELSE 0 END)
                        WHEN 5 THEN \'CRITICAL\' WHEN 4 THEN \'ERROR\' WHEN 3 THEN \'WARNING\' WHEN 2 THEN \'NOTICE\' WHEN 1 THEN \'INFO\' ELSE \'DEBUG\' END AS severity,
                    MAX(e.title) AS title, MAX(e.code) AS code, MIN(e.occurred_at) AS first_seen,
                    MAX(e.occurred_at) AS last_seen, COUNT(*) AS occurrences,
                    COUNT(DISTINCT e.user_id) AS affected_users, COUNT(DISTINCT e.route) AS routes,
                    (SELECT latest.event_uuid FROM monitoring_event latest
                      WHERE latest.incident_signature = e.incident_signature
                        AND latest.incident_status IN (\'open\', \'in_progress\')
                      ORDER BY latest.occurred_at DESC, latest.id DESC LIMIT 1) AS latest_event
               FROM monitoring_event e WHERE e.incident_signature IS NOT NULL AND e.incident_status IN (\'open\', \'in_progress\')
               GROUP BY e.incident_signature ORDER BY last_seen DESC LIMIT '.max(1, min(200, $limit)),
        );
    }

    /** Counts the small set of signals used by the scheduled alert check. */
    public function alertCounts(int $windowMinutes): array
    {
        $since = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify('-'.max(1, min(1440, $windowMinutes)).' minutes')
            ->format('Y-m-d H:i:s');

        return $this->connection->fetchAssociative(
            'SELECT COUNT(CASE WHEN severity = \'CRITICAL\' THEN 1 END) AS critical,
                    COUNT(CASE WHEN http_status >= 500 AND http_status < 600 THEN 1 END) AS http_5xx,
                    COUNT(CASE WHEN code = \'login_failure\' THEN 1 END) AS login_failures,
                    COUNT(CASE WHEN category = \'database\' AND severity IN (\'ERROR\', \'CRITICAL\') THEN 1 END) AS database_errors,
                    COUNT(CASE WHEN code = \'slow_request\' THEN 1 END) AS slow_requests
               FROM monitoring_event WHERE occurred_at >= ?',
            [$since],
        ) ?: ['critical' => 0, 'http_5xx' => 0, 'login_failures' => 0, 'database_errors' => 0, 'slow_requests' => 0];
    }

    public function resolve(string $signature, int $userId): int
    {
        return $this->connection->executeStatement(
            'UPDATE monitoring_event SET incident_status = ?, resolved_at = UTC_TIMESTAMP(), resolved_by_id = ? WHERE incident_signature = ? AND incident_status <> ?',
            ['resolved', $userId, $signature, 'resolved'],
        );
    }

    public function incidentExists(string $signature): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM monitoring_event WHERE incident_signature = ?', [$signature]) > 0;
    }

    public function addNote(string $signature, ?int $authorId, ?string $authorName, string $note): void
    {
        $this->connection->insert('monitoring_incident_note', [
            'incident_signature' => $signature,
            'author_id' => $authorId,
            'author_name' => $authorName,
            'note' => $note,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function notes(string $signature): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT author_name, note, created_at FROM monitoring_incident_note WHERE incident_signature = ? ORDER BY created_at DESC LIMIT 50',
            [$signature],
        );
    }

    public function updateIncidentStatus(string $signature, string $status): void
    {
        $this->connection->executeStatement(
            'UPDATE monitoring_event SET incident_status = ?, resolved_at = NULL, resolved_by_id = NULL WHERE incident_signature = ?',
            [$status, $signature],
        );
    }

    public function exportRows(array $filters, int $limit = 5000): array
    {
        $result = $this->events($filters, 1, min(5000, $limit));

        return $result['items'];
    }

    private function decode(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
