<?php

declare(strict_types=1);

namespace App\Command;

use App\Monitoring\MonitoringRepository;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use App\Email\ManagedMailer;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

#[AsCommand(name: 'app:monitoring:alert-check', description: 'Envoie des alertes regroupées lorsque les seuils de supervision sont dépassés.')]
final class MonitoringAlertsCommand extends Command
{
    public function __construct(
        private readonly MonitoringRepository $monitoring,
        private readonly CacheItemPoolInterface $cache,
        private readonly ManagedMailer $mailer,
        private readonly LoggerInterface $logger,
        private readonly string $defaultRecipient,
        private readonly string $publicUrl,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('recipient', null, InputOption::VALUE_REQUIRED, 'Adresse de réception des alertes (sinon MONITORING_ALERT_RECIPIENT)')
            ->addOption('window-minutes', null, InputOption::VALUE_REQUIRED, 'Période d’analyse (sinon réglage de la supervision)')
            ->addOption('critical', null, InputOption::VALUE_REQUIRED, 'Seuil d’erreurs critiques (sinon réglage de la supervision)')
            ->addOption('http-5xx', null, InputOption::VALUE_REQUIRED, 'Seuil d’erreurs HTTP 5xx (sinon réglage de la supervision)')
            ->addOption('login-failures', null, InputOption::VALUE_REQUIRED, 'Seuil d’échecs de connexion (sinon réglage de la supervision)')
            ->addOption('database-errors', null, InputOption::VALUE_REQUIRED, 'Seuil d’erreurs de base de données (sinon réglage de la supervision)')
            ->addOption('slow-requests', null, InputOption::VALUE_REQUIRED, 'Seuil de requêtes lentes (sinon réglage de la supervision)')
            ->addOption('cooldown-minutes', null, InputOption::VALUE_REQUIRED, 'Délai avant renvoi du même type d’alerte (sinon réglage de la supervision)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $recipient = trim((string) ($input->getOption('recipient') ?: $this->defaultRecipient));
        if ($recipient === '') {
            $io->comment('Aucun destinataire configuré. Définissez MONITORING_ALERT_RECIPIENT ou --recipient.');

            return Command::SUCCESS;
        }
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $io->error('L’adresse destinataire des alertes est invalide.');

            return Command::INVALID;
        }
        if (!$this->monitoring->isReady()) {
            $io->comment('Le journal de supervision n’est pas initialisé; aucune alerte n’a été évaluée.');

            return Command::SUCCESS;
        }

        try {
            $settings = $this->monitoring->settings();
            $windowMinutes = max(1, min(1440, (int) ($input->getOption('window-minutes') ?? $settings['alert_window_minutes'])));
            $cooldownMinutes = max(1, min(1440, (int) ($input->getOption('cooldown-minutes') ?? $settings['alert_cooldown_minutes'])));
            $counts = $this->monitoring->alertCounts($windowMinutes);
        } catch (\Throwable $exception) {
            $this->logger->error('Monitoring alert check failed.', ['exception_class' => $exception::class]);
            $io->error('Impossible de lire les indicateurs de supervision. Consultez les logs serveur.');

            return Command::FAILURE;
        }

        $rules = [
            'critical' => ['Erreurs critiques', 'critical', (int) ($input->getOption('critical') ?? $settings['alert_critical'])],
            'http_5xx' => ['Erreurs HTTP 5xx', 'http_5xx', (int) ($input->getOption('http-5xx') ?? $settings['alert_http_5xx'])],
            'login_failures' => ['Échecs d’authentification', 'login_failures', (int) ($input->getOption('login-failures') ?? $settings['alert_login_failures'])],
            'database_errors' => ['Erreurs de base de données', 'database_errors', (int) ($input->getOption('database-errors') ?? $settings['alert_database_errors'])],
            'slow_requests' => ['Requêtes lentes', 'slow_requests', (int) ($input->getOption('slow-requests') ?? $settings['alert_slow_requests'])],
        ];
        $alerts = [];
        foreach ($rules as $key => [$label, $countKey, $threshold]) {
            $count = (int) ($counts[$countKey] ?? 0);
            if ($threshold < 1 || $count < $threshold) {
                continue;
            }
            $item = $this->cache->getItem('monitoring-alert-'.hash('sha256', $key));
            if ($item->isHit()) {
                continue;
            }
            $alerts[$key] = ['label' => $label, 'count' => $count, 'threshold' => $threshold];
        }

        if ($alerts === []) {
            $io->success('Aucun seuil d’alerte dépassé.');

            return Command::SUCCESS;
        }

        $host = parse_url($this->publicUrl, PHP_URL_HOST);
        $domain = is_string($host) && str_contains($host, '.') ? $host : 'sym-boost.com';
        $lines = [sprintf('Des seuils de supervision ont été dépassés sur les %d dernières minutes :', $windowMinutes), ''];
        foreach ($alerts as $alert) {
            $lines[] = sprintf('• %s : %d (seuil : %d)', $alert['label'], $alert['count'], $alert['threshold']);
        }
        $lines[] = '';
        $lines[] = 'Connectez-vous au centre de supervision pour consulter les événements associés.';

        try {
            $this->mailer->send('monitoring.alert', (new Email())
                ->from(new Address('no-reply@'.$domain, 'SYM Boost · Supervision'))
                ->to($recipient)
                ->subject('Alerte de supervision · SYM Boost')
                ->text(implode("\n", $lines)), ['details' => implode("\n", $lines)]);
        } catch (\Throwable $exception) {
            $this->logger->error('Monitoring alert email could not be sent.', ['exception_class' => $exception::class, 'alert_types' => array_keys($alerts)]);
            $io->error('L’alerte n’a pas pu être envoyée. Consultez les logs serveur.');

            return Command::FAILURE;
        }

        foreach (array_keys($alerts) as $key) {
            $item = $this->cache->getItem('monitoring-alert-'.hash('sha256', $key));
            $item->set(true);
            $item->expiresAfter($cooldownMinutes * 60);
            $this->cache->save($item);
        }
        $io->success(sprintf('Alerte envoyée à %s. Les répétitions sont limitées pendant %d minutes.', $recipient, $cooldownMinutes));

        return Command::SUCCESS;
    }
}
