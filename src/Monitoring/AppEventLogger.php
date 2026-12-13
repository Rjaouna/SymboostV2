<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Bundle\SecurityBundle\Security;

final class AppEventLogger
{
    private const CATEGORIES = ['activity', 'network', 'error', 'security', 'performance', 'database', 'api', 'system', 'audit', 'communication'];
    private const SEVERITIES = ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL'];
    private ?bool $tableReady = null;
    private int $schemaCheckedAt = 0;

    public function __construct(
        private readonly Connection $connection,
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        private readonly LogSanitizer $sanitizer,
        private readonly LoggerInterface $logger,
        private readonly string $secret,
    ) {}

    /** Stores a normalized event. Monitoring failures never interrupt the business action. */
    public function record(array $event): ?string
    {
        $code = 'application_event';
        $category = 'system';
        try {
            $rawCode = $event['code'] ?? null;
            $code = $this->sanitizer->text(is_scalar($rawCode) ? (string) $rawCode : 'application_event', 100);
            $rawCategory = $event['category'] ?? null;
            $category = is_string($rawCategory) && in_array($rawCategory, self::CATEGORIES, true) ? $rawCategory : 'system';

            return $this->persist($event);
        } catch (\Throwable $exception) {
            $this->fallback($code, $category, $exception, $event);

            return null;
        }
    }

    private function persist(array $event): ?string
    {
        $request = ($event['request'] ?? null) instanceof Request ? $event['request'] : $this->requestStack->getCurrentRequest();
        $code = $this->sanitizer->text((string) ($event['code'] ?? 'application_event'), 100);
        $category = in_array($event['category'] ?? null, self::CATEGORIES, true) ? $event['category'] : 'system';
        $severity = strtoupper((string) ($event['severity'] ?? 'INFO'));
        $severity = in_array($severity, self::SEVERITIES, true) ? $severity : 'INFO';
        $source = in_array($event['source'] ?? null, ['frontend', 'backend', 'system', 'audit'], true) ? $event['source'] : 'backend';
        $occurredAt = $event['occurred_at'] ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if (!$occurredAt instanceof \DateTimeImmutable) {
            $occurredAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        }

        $user = ($event['user'] ?? null) instanceof User ? $event['user'] : $this->security->getUser();
        $userId = $user instanceof User ? $user->getId() : null;
        $userName = $user instanceof User ? ($user->getNomResponsable() ?: null) : null;
        $roles = $user instanceof User ? array_values(array_unique($user->getRoles())) : [];
        $sessionId = $request?->hasSession() ? $request->getSession()->getId() : null;
        $route = $event['route'] ?? $request?->attributes->get('_route');
        $route = is_string($route) ? $this->sanitizer->text($route, 180) : null;
        $path = $this->sanitizer->path($event['url'] ?? $request?->getPathInfo());
        $module = $event['module'] ?? ($path ? trim(explode('/', trim($path, '/'))[0] ?? '', '/') : null);
        $module = is_string($module) && $module !== '' ? $this->sanitizer->text($module, 100) : null;
        $correlationId = $event['correlation_id'] ?? $request?->attributes->get('_sb_correlation_id');
        $correlationId = is_string($correlationId) && preg_match('/^[a-f0-9-]{36}$/i', $correlationId) ? $correlationId : null;
        $metadata = $this->sanitizer->metadata(is_array($event['metadata'] ?? null) ? $event['metadata'] : []);
        $technical = isset($event['technical_details']) && is_string($event['technical_details'])
            ? $this->sanitizer->text($event['technical_details'])
            : null;
        $signature = null;
        $incidentStatus = null;
        if (in_array($severity, ['ERROR', 'CRITICAL'], true)) {
            $signatureSeed = implode('|', [$category, $code, $route ?? $path ?? '', (string) ($metadata['exceptionClass'] ?? '')]);
            $signature = hash('sha256', strtolower($signatureSeed));
            $incidentStatus = 'open';
        }

        $uuid = is_string($event['event_uuid'] ?? null) && preg_match('/^[a-f0-9-]{36}$/i', $event['event_uuid'])
            ? $event['event_uuid']
            : self::uuid();
        $event['event_uuid'] = $uuid;
        $row = [
            'event_uuid' => $uuid,
            'occurred_at' => $occurredAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'received_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            'category' => $category,
            'severity' => $severity,
            'code' => $code,
            'title' => $this->sanitizer->text((string) ($event['title'] ?? $code), 180),
            'description' => isset($event['description']) ? $this->sanitizer->text((string) $event['description'], 2000) : null,
            'user_id' => $userId,
            'user_name' => $userName !== null ? $this->sanitizer->text($userName, 170) : null,
            'user_roles' => json_encode($roles, JSON_THROW_ON_ERROR),
            'session_hash' => $sessionId ? hash_hmac('sha256', $sessionId, $this->secret) : null,
            'route' => $route,
            'url' => $path,
            'method' => $request?->getMethod(),
            'http_status' => isset($event['http_status']) ? (int) $event['http_status'] : null,
            'module' => $module,
            'entity_type' => isset($event['entity_type']) ? $this->sanitizer->text((string) $event['entity_type'], 100) : null,
            'entity_id' => isset($event['entity_id']) ? $this->sanitizer->text((string) $event['entity_id'], 100) : null,
            'user_agent' => $request ? $this->sanitizer->text($request->headers->get('User-Agent', ''), 255) : null,
            'duration_ms' => isset($event['duration_ms']) ? max(0, min(3600000, (int) $event['duration_ms'])) : null,
            'downtime_duration_ms' => isset($event['downtime_duration_ms']) ? max(0, min(604800000, (int) $event['downtime_duration_ms'])) : null,
            'source' => $source,
            'correlation_id' => $correlationId,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'technical_details' => $technical,
            'incident_signature' => $signature,
            'incident_status' => $incidentStatus,
            'resolved_at' => null,
            'resolved_by_id' => null,
        ];

        try {
            if ($this->tableReady === null || hrtime(true) - $this->schemaCheckedAt > 30_000_000_000) {
                try {
                    $this->tableReady = $this->connection->createSchemaManager()->tablesExist(['monitoring_event']);
                } catch (\Throwable) {
                    $this->tableReady = false;
                }
                $this->schemaCheckedAt = hrtime(true);
            }
            if (!$this->tableReady) {
                if (in_array($severity, ['ERROR', 'CRITICAL'], true) || $source === 'audit') {
                    $this->fallback($code, $category, new \RuntimeException('Monitoring storage is not initialized.'), $event);
                }
                return null;
            }
            return $this->connection->transactional(function (Connection $connection) use ($uuid, $signature, $row): string {
                if ($connection->fetchOne('SELECT 1 FROM monitoring_event WHERE event_uuid = ?', [$uuid])) {
                    return $uuid;
                }
                if ($signature !== null) {
                    // Reopening and recording the occurrence are one transaction.
                    $connection->executeStatement(
                        'UPDATE monitoring_event SET incident_status = ?, resolved_at = NULL, resolved_by_id = NULL WHERE incident_signature = ? AND incident_status = ?',
                        ['open', $signature, 'resolved'],
                    );
                }
                $connection->insert('monitoring_event', $row);

                return $uuid;
            });
        } catch (UniqueConstraintViolationException) {
            return $uuid;
        } catch (\Throwable $exception) {
            $this->tableReady = null;
            if (in_array($severity, ['ERROR', 'CRITICAL'], true) || $source === 'audit') $this->fallback($code, $category, $exception, $event);
            return null;
        }
    }

    private function fallback(string $code, string $category, \Throwable $exception, array $event = []): void
    {
        try {
            $context = [
                'event_code' => $code,
                'category' => $category,
                'exception_class' => $exception::class,
            ];
            if (($event['source'] ?? null) === 'audit') {
                $context['event_uuid'] = $event['event_uuid'] ?? null;
                $context['event_title'] = $this->sanitizer->text((string) ($event['title'] ?? $code), 180);
                $context['entity_type'] = isset($event['entity_type']) ? $this->sanitizer->text((string) $event['entity_type'], 100) : null;
                $context['entity_id'] = isset($event['entity_id']) ? $this->sanitizer->text((string) $event['entity_id'], 100) : null;
                $context['metadata'] = $this->sanitizer->metadata(is_array($event['metadata'] ?? null) ? $event['metadata'] : []);
            }
            $this->logger->error('Supervision event could not be persisted; file logging is the fallback.', $context);
        } catch (\Throwable) {
            // Logging must never create a second failure or break the request.
        }
    }

    private static function uuid(): string
    {
        $hex = bin2hex(random_bytes(16));
        $hex[12] = '4';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

        return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12)]);
    }
}
