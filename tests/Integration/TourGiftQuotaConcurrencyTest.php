<?php

namespace App\Tests\Integration;

use App\Entity\{Chapelet, User};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class TourGiftQuotaConcurrencyTest extends TestCase
{
    public function testThreeSimultaneousScansCannotAllTakeTheLastFreeBundle(): void
    {
        if (getenv('APP_MYSQL_AUDIT_TEST') !== '1') self::markTestSkipped('Opt-in isolated local MySQL audit.');
        $source = DriverManager::getConnection(['url' => $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL']]);
        $parameters = $source->getParams();
        if (!in_array($parameters['host'] ?? '', ['localhost', '127.0.0.1'], true) || $source->getDatabasePlatform()->getName() !== 'mysql') self::markTestSkipped('Local MySQL only.');
        unset($parameters['dbname'], $parameters['url']);
        $source->close();
        $admin = DriverManager::getConnection($parameters);
        $database = 'symboost_audit_test_'.bin2hex(random_bytes(6));
        $admin->executeStatement('CREATE DATABASE '.$admin->quoteIdentifier($database));
        $parameters['dbname'] = $database;
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection($parameters));
        $workers = [];
        try {
            SurpriseGiftEnvironment::schema($manager);
            $fixture = AsyncUiEnvironment::seed($manager);
            $fixture['types'][0]->setQuotaSimOffertes(1)->setGiftOnly(false);
            $manager->flush();
            $seller = $manager->createQueryBuilder()->select('u')->from(User::class, 'u')->where('u.email = :email')->setParameter('email', 'commercial-ajax@example.test')->getQuery()->getSingleResult();
            $bundles = $manager->createQueryBuilder()->select('b')->from(Chapelet::class, 'b')->orderBy('b.id')->getQuery()->getResult();
            $start = microtime(true) + 1;
            foreach ($bundles as $bundle) {
                $worker = new Process([PHP_BINARY, '-d', 'xdebug.mode=off', dirname(__DIR__).'/Fixtures/tour_gift_worker.php',
                    (string) $fixture['reseller']->getId(), (string) $bundle->getId(), (string) $fixture['tour']->getId(), (string) $seller->getId(), (string) $start], dirname(__DIR__, 2),
                    ['AUDIT_WORKER_DB' => base64_encode(json_encode($parameters, JSON_THROW_ON_ERROR))]);
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }
            self::assertCount(1, array_filter($results, fn ($result) => $result['offered']));
            $db = $manager->getConnection();
            self::assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM commande WHERE field_tour_id = ?', [$fixture['tour']->getId()]));
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM commande WHERE field_gift = 1'));
            self::assertEquals(24.70, $db->fetchOne('SELECT SUM(total) FROM commande WHERE field_tour_id = ?', [$fixture['tour']->getId()]));
            self::assertSame(15, (int) $db->fetchOne('SELECT COUNT(*) FROM carte_sim WHERE reserved = 1'));
        } finally {
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop();
            $manager->getConnection()->close();
            $manager->close();
            if (preg_match('/^symboost_audit_test_[a-f0-9]{12}$/D', $database)) $admin->executeStatement('DROP DATABASE '.$admin->quoteIdentifier($database));
            $admin->close();
        }
    }
}
