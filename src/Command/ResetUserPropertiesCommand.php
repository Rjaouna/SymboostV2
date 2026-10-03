<?php
// src/Command/ResetUserPropertiesCommand.php
namespace App\Command;

use App\Service\MonthlyUsageResetService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:reset-user-properties')]
final class ResetUserPropertiesCommand extends Command
{
    public function __construct(private readonly MonthlyUsageResetService $monthlyUsageResetService)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('Reset all user properties to zero at the beginning of each month.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->monthlyUsageResetService->reset();

        $output->writeln(sprintf('%d utilisateur(s) réinitialisé(s).', $result->usersReset));
        $output->writeln(sprintf('%d notification(s) envoyée(s).', $result->notificationsSent));

        if ($result->notificationsFailed > 0) {
            $output->writeln(sprintf('%d notification(s) non envoyée(s).', $result->notificationsFailed));
        }

        return Command::SUCCESS;
    }
}
