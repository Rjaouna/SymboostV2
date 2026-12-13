<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Monitoring\AppEventLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class RequestMonitoringSubscriber implements EventSubscriberInterface
{
    private const SLOW_REQUEST_MS = 2000;

    public function __construct(private readonly AppEventLogger $events) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', -8],
            KernelEvents::RESPONSE => ['onResponse', -8],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $incoming = $request->headers->get('X-Correlation-ID', '');
        $request->attributes->set('_sb_correlation_id', preg_match('/^[a-f0-9-]{36}$/i', $incoming) ? $incoming : self::uuid());
        $request->attributes->set('_sb_started_at', hrtime(true));
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();
        $correlationId = $request->attributes->get('_sb_correlation_id');
        if (is_string($correlationId)) {
            $response->headers->set('X-Correlation-ID', $correlationId);
        }
        $startedAt = $request->attributes->get('_sb_started_at');
        $duration = is_int($startedAt) ? (int) round((hrtime(true) - $startedAt) / 1_000_000) : null;
        $status = $response->getStatusCode();

        if ($request->attributes->get('_sb_exception_logged')) {
            return;
        }

        if ($status >= 500) {
            $this->events->record([
                'code' => 'http_'.$status,
                'category' => 'error',
                'severity' => 'ERROR',
                'title' => 'Erreur HTTP '.$status,
                'description' => 'La requête n’a pas pu être traitée.',
                'http_status' => $status,
                'duration_ms' => $duration,
                'request' => $request,
                'source' => 'backend',
            ]);
            return;
        }

        if (in_array($status, [401, 403, 429], true)) {
            $this->events->record([
                'code' => 'http_'.$status,
                'category' => 'security',
                'severity' => $status === 429 ? 'WARNING' : 'NOTICE',
                'title' => match ($status) { 401 => 'Authentification requise', 403 => 'Accès refusé', default => 'Limite de requêtes atteinte' },
                'description' => 'Une requête a été refusée par les contrôles de sécurité.',
                'http_status' => $status,
                'duration_ms' => $duration,
                'request' => $request,
                'source' => 'backend',
            ]);
        }

        if ($duration !== null && $duration >= self::SLOW_REQUEST_MS) {
            $this->events->record([
                'code' => 'slow_request',
                'category' => 'performance',
                'severity' => 'WARNING',
                'title' => 'Requête lente',
                'description' => 'Le temps de réponse a dépassé le seuil de surveillance.',
                'http_status' => $status,
                'duration_ms' => $duration,
                'request' => $request,
                'source' => 'backend',
            ]);
        }
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20);
    }
}
