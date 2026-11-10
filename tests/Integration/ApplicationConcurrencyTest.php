<?php

namespace App\Tests\Integration;

use App\Entity\{Bonus, Chapelet, Commande};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class ApplicationConcurrencyTest extends TestCase
{
    /** @dataProvider operations */
    public function testCompetingRequestsCannotDuplicateStockOrInvoices(string $operation): void
    {
        if (getenv('APP_MYSQL_AUDIT_TEST') !== '1') self::markTestSkipped('Opt-in isolated MySQL audit: APP_MYSQL_AUDIT_TEST=1.');
        $source = DriverManager::getConnection(['url' => $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL']]);
        $parameters = $source->getParams();
        if (!in_array($parameters['host'] ?? '', ['localhost', '127.0.0.1'], true) || $source->getDatabasePlatform()->getName() !== 'mysql') self::markTestSkipped('Local MySQL only.');
        unset($parameters['dbname'], $parameters['url']); $source->close();
        $admin = DriverManager::getConnection($parameters);
        $database = 'symboost_audit_test_'.bin2hex(random_bytes(6));
        $admin->executeStatement('CREATE DATABASE '.$admin->quoteIdentifier($database));
        $parameters['dbname'] = $database;
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection($parameters));
        $workers = [];
        try {
            SurpriseGiftEnvironment::schema($manager);
            $fixture = AsyncUiEnvironment::seed($manager);
            $order = $manager->createQueryBuilder()->select('o')->from(Commande::class, 'o')->where('o.numero = :number')->setParameter('number', 'AJAX-ORDER-1')->getQuery()->getSingleResult();
            $order->setStatus('validee')->setQtevalidee(5); $manager->flush();
            $bundle = $manager->createQueryBuilder()->select('b')->from(Chapelet::class, 'b')->where('b.codeChapelet = :code')->setParameter('code', '02GBA000000001')->getQuery()->getSingleResult();
            $target = $operation === 'tier' ? $fixture['types'][0]->getId() : $bundle->getId();
            if ($operation === 'bonus') {
                $fixture['reseller']->setTotalBonus('0.00'); $manager->flush();
                $bonus = (new Bonus())->setUser($fixture['reseller'])->setValeur('20')->setMotif('Concurrence');
                (new \App\Service\BonusGrantService($manager))->grant($bonus);
                $target = $bonus->getId();
            }
            $start = microtime(true) + 1;
            for ($index = 0; $index < 3; ++$index) {
                $mode = $operation === 'bonus' ? ($index === 0 ? 'bonus-spend' : 'bonus-cancel') : $operation;
                $worker = new Process([PHP_BINARY, '-d', 'xdebug.mode=off', dirname(__DIR__).'/Fixtures/audit_concurrency_worker.php',
                    $mode, (string) $fixture['reseller']->getId(), (string) $target, (string) $start], dirname(__DIR__, 2),
                    ['AUDIT_WORKER_DB' => base64_encode(json_encode($parameters, JSON_THROW_ON_ERROR))]);
                $worker->setTimeout(30); $worker->start(); $workers[] = $worker;
            }
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }
            $db = $manager->getConnection();
            if ($operation === 'invoice') {
                self::assertSame(1, array_sum(array_column($results, 'generated')));
                self::assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM facture'));
                self::assertSame(1, (int) $db->fetchOne('SELECT factured FROM commande WHERE id = ?', [$order->getId()]));
            } elseif ($operation === 'bonus') {
                self::assertSame(1, count(array_filter($results, fn ($result) => ($result['spent'] ?? false) || ($result['cancelled'] ?? false))));
                $row = $db->fetchAssociative('SELECT consumed_cents, cancelled_at FROM bonus WHERE id = ?', [$target]);
                $balance = $db->fetchOne('SELECT total_bonus FROM user WHERE id = ?', [$fixture['reseller']->getId()]);
                if ($row['cancelled_at'] !== null) {
                    self::assertSame(0, (int) $row['consumed_cents']); self::assertSame('0.00', $balance);
                } else {
                    self::assertSame(1235, (int) $row['consumed_cents']); self::assertSame('7.65', $balance);
                }
                self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM bonus'));
            } elseif ($operation === 'tier') {
                self::assertCount(1, array_filter($results, fn ($result) => $result['saved'] ?? false));
                self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM limitation WHERE type_carte_id = ? AND limite = 5', [$target]));
            } else {
                self::assertCount(1, array_filter($results, fn ($result) => $result['reserved'] ?? false));
                self::assertSame(5, (int) $db->fetchOne('SELECT COUNT(*) FROM carte_sim WHERE reserved = 1'));
                self::assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM commande'));
            }
        } finally {
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop();
            $manager->getConnection()->close(); $manager->close();
            if (preg_match('/^symboost_audit_test_[a-f0-9]{12}$/D', $database)) $admin->executeStatement('DROP DATABASE '.$admin->quoteIdentifier($database));
            $admin->close();
        }
    }

    public static function operations(): iterable { yield ['stock']; yield ['invoice']; yield ['bonus']; yield ['tier']; }
}
