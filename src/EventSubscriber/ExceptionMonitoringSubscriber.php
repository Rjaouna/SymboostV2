<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Monitoring\AppEventLogger;
use Doctrine\DBAL\Exception as DBALException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class ExceptionMonitoringSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly AppEventLogger $events) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', 96]];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        if ($status < 500 && !in_array($status, [401, 403], true)) {
            return;
        }

        $isDatabase = $exception instanceof DBALException || str_contains($exception::class, 'PDO');
        $category = $isDatabase ? 'database' : ($status < 500 ? 'security' : 'error');
        $code = $isDatabase ? 'database_exception' : 'exception_http_'.$status;
        $trace = [];
        foreach (array_slice($exception->getTrace(), 0, 12) as $frame) {
            $trace[] = [
                'file' => isset($frame['file']) ? basename((string) $frame['file']) : null,
                'line' => isset($frame['line']) ? (int) $frame['line'] : null,
                'call' => isset($frame['class']) ? (string) $frame['class'].'::'.(string) ($frame['function'] ?? '') : (string) ($frame['function'] ?? ''),
            ];
        }
        $request->attributes->set('_sb_exception_logged', true);
        $this->events->record([
            'code' => $code,
            'category' => $category,
            'severity' => $status >= 500 ? 'ERROR' : 'NOTICE',
            'title' => $isDatabase ? 'Erreur de base de données' : ($status >= 500 ? 'Erreur technique' : 'Accès refusé'),
            'description' => $status >= 500 ? 'Une erreur a empêché le traitement de la requête.' : 'Une requête a été refusée.',
            'http_status' => $status,
            'request' => $request,
            'source' => 'backend',
            'metadata' => ['exceptionClass' => $exception::class],
            'technical_details' => json_encode([
                'exception' => $exception::class,
                'file' => basename($exception->getFile()),
                'line' => $exception->getLine(),
                'trace' => $trace,
            ], JSON_THROW_ON_ERROR),
        ]);
    }
}
