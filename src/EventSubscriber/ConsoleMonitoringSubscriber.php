<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Monitoring\AppEventLogger;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class ConsoleMonitoringSubscriber implements EventSubscriberInterface
{
    /** @var array{name: string, start: int, failed: bool}|null */
    private ?array $command = null;

    public function __construct(private readonly AppEventLogger $events) {}

    public static function getSubscribedEvents(): array
    {
        return [
            ConsoleEvents::COMMAND => 'onCommand',
            ConsoleEvents::ERROR => 'onError',
            ConsoleEvents::TERMINATE => 'onTerminate',
        ];
    }

    public function onCommand(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();
        $name = $command?->getName();
        if (!$name || !str_starts_with($name, 'app:')) {
            return;
        }
        $this->command = ['name' => $name, 'start' => hrtime(true), 'failed' => false];
    }

    public function onError(ConsoleErrorEvent $event): void
    {
        $commandName = $event->getCommand()?->getName();
        if (!$commandName || !str_starts_with($commandName, 'app:')) {
            return;
        }
        $this->command ??= ['name' => $commandName, 'start' => hrtime(true), 'failed' => false];
        $this->command['failed'] = true;
        $exception = $event->getError();
        $this->events->record([
            'code' => 'command_error_'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $commandName),
            'category' => 'system',
            'severity' => 'ERROR',
            'title' => 'Échec de la commande '.$commandName,
            'description' => 'Une commande applicative s’est terminée avec une erreur.',
            'source' => 'system',
            'module' => 'console',
            'duration_ms' => (int) round((hrtime(true) - $this->command['start']) / 1_000_000),
            'metadata' => ['command' => $commandName, 'exceptionClass' => $exception::class],
            'technical_details' => $exception::class,
        ]);
    }

    public function onTerminate(ConsoleTerminateEvent $event): void
    {
        $command = $this->command;
        if ($command === null) {
            return;
        }
        $this->command = null;
        if ($event->getCommand()?->getName() !== $command['name']) {
            return;
        }
        if ($command['failed'] || $event->getExitCode() !== 0) {
            return;
        }
        $this->events->record([
            'code' => 'command_completed',
            'category' => 'system',
            'severity' => 'INFO',
            'title' => 'Commande terminée',
            'description' => 'Une commande applicative s’est terminée avec succès.',
            'source' => 'system',
            'module' => 'console',
            'duration_ms' => (int) round((hrtime(true) - $command['start']) / 1_000_000),
            'metadata' => ['command' => $command['name'], 'exitCode' => 0],
        ]);
    }
}
