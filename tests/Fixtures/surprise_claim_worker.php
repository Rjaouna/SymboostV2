<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Entity\User;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Clock\MockClock;

$parameters = json_decode(base64_decode((string) getenv('SURPRISE_WORKER_DB')), true, flags: JSON_THROW_ON_ERROR);
if (!preg_match('/^symboost_gifts_test_[a-f0-9]{12}$/D', $parameters['dbname'] ?? '')) { exit(2); }
$manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection($parameters));
$user = $manager->find(User::class, (int) $argv[1]);
$service = SurpriseGiftEnvironment::service($manager, new MockClock($argv[3]));
while (microtime(true) < (float) $argv[4]) usleep(1000);
try {
    $win = $service->claim($user, (int) $argv[2]);
    echo json_encode(['win' => $win->getId(), 'order' => $win->getCommande()->getId()]);
} catch (\DomainException) {
    echo json_encode(['denied' => true]);
} catch (\Throwable $error) {
    echo json_encode(['error' => get_class($error), 'message' => $error->getMessage()]);
    exit(2);
} finally { $manager->getConnection()->close(); }
