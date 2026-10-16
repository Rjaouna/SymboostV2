<?php

namespace App\Tests\Integration;

use App\Entity\SurpriseAppearance;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class SurpriseGiftConcurrencyTest extends TestCase
{
    public function testConcurrentClaimsAndDuplicateClicksCannotOverdrawTheLastGift(): void
    {
        if (getenv('SURPRISE_MYSQL_TEST') !== '1') { self::markTestSkipped('Opt-in local MySQL concurrency test: SURPRISE_MYSQL_TEST=1.'); }
        $source = DriverManager::getConnection(['url' => $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL']]);
        $parameters = $source->getParams();
        if (!in_array($parameters['host'] ?? '', ['localhost', '127.0.0.1'], true) || $source->getDatabasePlatform()->getName() !== 'mysql') {
            self::markTestSkipped('This test only creates an isolated database on local MySQL.');
        }
        unset($parameters['dbname'], $parameters['url']);
        $source->close();
        $admin = DriverManager::getConnection($parameters);
        $database = 'symboost_gifts_test_'.bin2hex(random_bytes(6));
        $admin->executeStatement('CREATE DATABASE '.$admin->quoteIdentifier($database));
        $parameters['dbname'] = $database;
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection($parameters));
        $workers = [];
        try {
            SurpriseGiftEnvironment::schema($manager);
            $now = new \DateTimeImmutable('2026-10-14 10:00:00 UTC');
            $campaign = SurpriseGiftEnvironment::campaign($manager, $now)->setMaxWinners(1);
            $users = [SurpriseGiftEnvironment::reseller($manager, 'first@example.test'), SurpriseGiftEnvironment::reseller($manager, 'second@example.test')];
            $appearances = [];
            foreach ($users as $user) {
                $appearance = new SurpriseAppearance($campaign, $user, '2026-10-14', 0, $now->modify('-1 minute'), $now->modify('+9 minutes'), $now->modify('+4 minutes'), $now);
                $manager->persist($appearance);
                $appearances[] = $appearance;
            }
            $manager->flush();
            $start = microtime(true) + 1.5;
            foreach ([0, 1, 0, 1] as $index) {
                $worker = new Process([PHP_BINARY, '-d', 'xdebug.mode=off', dirname(__DIR__).'/Fixtures/surprise_claim_worker.php', (string) $users[$index]->getId(), (string) $appearances[$index]->getId(), $now->format(DATE_ATOM), (string) $start], dirname(__DIR__, 2), ['SURPRISE_WORKER_DB' => base64_encode(json_encode($parameters, JSON_THROW_ON_ERROR))]);
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $wins = [];
            $denied = 0;
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
                self::assertJson($worker->getOutput());
                $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                if (isset($result['win'])) $wins[] = $result['win'];
                else ++$denied;
            }
            self::assertCount(2, $wins, 'The winning reseller receives the same result on both clicks.');
            self::assertCount(1, array_unique($wins));
            self::assertSame(2, $denied);
            $connection = $manager->getConnection();
            self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM surprise_win'));
            self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM commande'));
            self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM facture'));
            self::assertSame(5, (int) $connection->fetchOne('SELECT qte FROM commande'));
            self::assertSame(1, (int) $connection->fetchOne('SELECT wins_count FROM surprise_campaign'));
            self::assertSame('exhausted', $connection->fetchOne('SELECT status FROM surprise_campaign'));
            self::assertSame(14, (int) $connection->fetchOne('SELECT SUM(sim5_usage) FROM user'));
        } finally {
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop();
            $manager->close();
            $manager->getConnection()->close();
            if (preg_match('/^symboost_gifts_test_[a-f0-9]{12}$/D', $database)) $admin->executeStatement('DROP DATABASE '.$admin->quoteIdentifier($database));
            $admin->close();
        }
    }
}
