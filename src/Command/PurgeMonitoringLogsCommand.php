<?php

declare(strict_types=1);

namespace App\Command;

use App\Monitoring\LogRetentionService;
use App\Monitoring\MonitoringRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:monitoring:purge', description: 'Supprime les événements arrivés à échéance selon les durées de conservation choisies.')]
final class PurgeMonitoringLogsCommand extends Command
{
    public function __construct(private readonly LogRetentionService $retention, private readonly MonitoringRepository $monitoring)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('activity-days', null, InputOption::VALUE_REQUIRED, 'Durée de conservation des événements ordinaires (sinon réglage de la supervision)')
            ->addOption('audit-days', null, InputOption::VALUE_REQUIRED, 'Durée de conservation des audits métier (sinon réglage de la supervision)')
            ->addOption('batch-size', null, InputOption::VALUE_REQUIRED, 'Nombre maximal de lignes supprimées par lot', '1000');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $settings = $this->monitoring->isReady() ? $this->monitoring->settings() : ['retention_activity_days' => 90, 'retention_audit_days' => 365];
            $counts = $this->retention->purge(
                (int) ($input->getOption('activity-days') ?? $settings['retention_activity_days']),
                (int) ($input->getOption('audit-days') ?? $settings['retention_audit_days']),
                (int) $input->getOption('batch-size'),
            );
        } catch (\Throwable $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        }
        $io->success(sprintf('Purge terminée : %d événements ordinaires, %d événements d’audit et %d notes supprimés.', $counts['activity'], $counts['audit'], $counts['notes']));

        return Command::SUCCESS;
    }
}
