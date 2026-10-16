<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Entity\SurpriseCampaign;
use App\Entity\SymaBusinessConfig;
use App\Entity\User;
use App\Service\SurpriseScheduleService;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;

if (PHP_SAPI !== 'cli') { exit(1); }
$path = dirname(__DIR__, 2).'/var/surprise-browser-test.sqlite';
$action = $argv[1] ?? 'create';
if ($action === 'create' && file_exists($path)) { throw new \RuntimeException('The isolated browser fixture already exists.'); }
$manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $path]));
if ($action === 'create') {
    SurpriseGiftEnvironment::schema($manager);
    $password = password_hash('Surprise-browser-test-2026', PASSWORD_BCRYPT);
    $reseller = SurpriseGiftEnvironment::reseller($manager, 'gift-browser@example.test')->setPassword($password);
    SurpriseGiftEnvironment::reseller($manager, 'admin-surprise@example.test')->setType('Administration')->setRoles(['ROLE_ADMIN'])->setPassword($password);
    $config = (new SymaBusinessConfig())->setNomDuResponsable('Test')->setEmail('test@example.test')->setNumeroDeTelephone('0600000000')->setNumeroDeFixe('0100000000')
        ->setRaisonSociale('Symboost - Test isole')->setNumeroDeRegistre('TEST')->setFormeJuridique('SAS')->setCodeApeNaf('0000Z')->setCapitalSocial('1000')
        ->setNumeroDeTvaIntracommunautaire('FR00000000000')->setNumeroSiret('00000000000000')->setAdresse('Adresse de test');
    $manager->persist($config);
    SurpriseGiftEnvironment::campaign($manager, new \DateTimeImmutable('now'))->setStatus('draft');
    $manager->flush();
    echo "Isolated browser fixture ready.\n";
} elseif ($action === 'schedule') {
    $campaign = $manager->find(SurpriseCampaign::class, 1);
    $reseller = $manager->find(User::class, 1);
    $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
    $start = $now->setTime((int) $now->format('H'), (int) $now->format('i'));
    $campaign->setDailyStart($start->format('H:i'))->setDailyEnd($start->modify('+15 minutes')->format('H:i'))->setAppearancesPerDay(1)->setDisplayMinutes(10)->setClaimMinutes(5)->setStatus('live');
    $schedule = new SurpriseScheduleService();
    for ($index = 0; $index < 10000; ++$index) {
        (new \ReflectionProperty(SurpriseCampaign::class, 'randomSeed'))->setValue($campaign, bin2hex(random_bytes(32)));
        $slot = $schedule->windows($campaign, $reseller->getId(), $now)[0];
        $seconds = $slot['start']->getTimestamp() - $now->getTimestamp();
        if ($seconds >= 40 && $seconds <= 70) break;
    }
    $campaign->touch();
    $manager->flush();
    echo 'Gift scheduled in '.$seconds." seconds in the isolated fixture.\n";
} else { throw new \InvalidArgumentException('Unknown fixture action.'); }
$manager->getConnection()->close();
