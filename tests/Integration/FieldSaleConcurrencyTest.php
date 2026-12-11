<?php

namespace App\Tests\Integration;

use App\Entity\{Commande, User};
use App\Tests\Support\{AsyncUiEnvironment, FieldSaleEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class FieldSaleConcurrencyTest extends TestCase
{
    /** @dataProvider races */
    public function testConcurrentFinalizationsCannotCreateDuplicateInvoices(string $race): void
    {
        $standalone = str_starts_with($race, 'standalone-');
        if ($standalone) $race = substr($race, strlen('standalone-'));
        $gift = str_starts_with($race, 'gift-');
        if ($gift) $race = substr($race, strlen('gift-'));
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
            if ($standalone) $fixture['reseller']->setTournee(null);
            $seller = $manager->createQueryBuilder()->select('u')->from(User::class, 'u')->where('u.email = :email')->setParameter('email', 'commercial-ajax@example.test')->getQuery()->getSingleResult();
            $order = $manager->createQueryBuilder()->select('o')->from(Commande::class, 'o')->where('o.numero = :number')->setParameter('number', 'AJAX-ORDER-1')->getQuery()->getSingleResult();
            $order->setStatus('validee')->setQtevalidee(5)->setCanalVente(Commande::CANAL_TERRAIN)->setSoldBy($seller->getNomResponsable())->setFieldSeller($seller)->setFieldTour($fixture['reseller']->getTournee());
            $selected = [$order];
            if ($gift) {
                $order->setTotal(0)->setMontantHt(0)->setFieldGift(true)->setFieldReferenceCents(2000000000);
                $second = (new Commande())->setNumero('GIFT-LARGE-REF')->setUser($fixture['reseller'])->setCodeClient($fixture['reseller']->getCodeClient())
                    ->setSimType($order->getSimType())->setTypeSim($order->getTypeSim())->setQte(5)->setQtevalidee(5)
                    ->setTotal(0)->setMontantHt(0)->setStatus('validee')->setCreatedAt(new \DateTimeImmutable())
                    ->setCanalVente(Commande::CANAL_TERRAIN)->setSoldBy($seller->getNomResponsable())->setFieldSeller($seller)
                    ->setFieldTour($fixture['reseller']->getTournee())->setFieldGift(true)->setFieldReferenceCents(2000000000);
                $manager->persist($second);
                $selected[] = $second;
            }
            $manager->flush();
            $ids = array_map(fn (Commande $sale): int => $sale->getId(), $selected);
            $data = ['operationId' => '11111111-1111-4111-8111-111111111111', 'orderIds' => $ids,
                'fingerprint' => FieldSaleEnvironment::service($manager, $seller)->quote($fixture['reseller'], $seller, $ids)['fingerprint'],
                'deliveryConfirmed' => true, 'paymentMethod' => $gift ? 'Sans paiement' : 'Espèces', 'paymentReceived' => true];
            $clients = [$fixture['reseller']];
            $orders = [$order];
            if ($race === 'last-clients') {
                for ($i = 1; $i < 3; ++$i) {
                    $client = SurpriseGiftEnvironment::reseller($manager, 'concurrent-visit-'.$i.'@example.test')
                        ->setTournee($fixture['reseller']->getTournee())->setDelivered(false);
                    $sale = (new Commande())->setNumero('CONCURRENT-VISIT-'.$i)->setUser($client)->setCodeClient($client->getCodeClient())
                        ->setSimType($order->getSimType())->setTypeSim($order->getTypeSim())->setQte(5)->setQtevalidee(5)
                        ->setTotal(12.35)->setMontantHt(12.35)->setStatus('validee')->setCreatedAt(new \DateTimeImmutable())
                        ->setCanalVente(Commande::CANAL_TERRAIN)->setSoldBy($seller->getNomResponsable())->setFieldSeller($seller)->setFieldTour($client->getTournee());
                    $manager->persist($sale);
                    $clients[] = $client;
                    $orders[] = $sale;
                }
                $manager->flush();
            }
            $start = microtime(true) + 1;
            for ($index = 0; $index < 3; ++$index) {
                $mode = $race === 'monthly' && $index === 0 ? 'monthly' : 'field';
                if (in_array($race, ['different-keys', 'last-clients'], true)) $data['operationId'] = str_repeat((string) ($index + 1), 8).'-1111-4111-8111-111111111111';
                $client = $clients[$race === 'last-clients' ? $index : 0];
                if ($race === 'last-clients') {
                    $data['orderIds'] = [$orders[$index]->getId()];
                    $data['fingerprint'] = FieldSaleEnvironment::service($manager, $seller)->quote($client, $seller, $data['orderIds'])['fingerprint'];
                }
                $worker = new Process([PHP_BINARY, '-d', 'xdebug.mode=off', dirname(__DIR__).'/Fixtures/field_invoice_worker.php',
                    $mode, (string) $client->getId(), (string) $seller->getId(), (string) $start], dirname(__DIR__, 2),
                    ['AUDIT_WORKER_DB' => base64_encode(json_encode($parameters, JSON_THROW_ON_ERROR)), 'FIELD_INVOICE_DATA' => json_encode($data, JSON_THROW_ON_ERROR)]);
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
            $db = $manager->getConnection();
            self::assertSame($race === 'last-clients' ? 5 : 3, (int) $db->fetchOne('SELECT COUNT(*) FROM facture'));
            self::assertSame(1, (int) $db->fetchOne('SELECT factured FROM commande WHERE id = ?', [$order->getId()]));
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_order_link WHERE order_id = ?', [$order->getId()]));
            if ($gift) {
                self::assertSame(4000000000, (int) $db->fetchOne('SELECT SUM(offered_discount_ht_cents) FROM ligne_facture'));
                self::assertSame(0, (int) $db->fetchOne("SELECT COUNT(*) FROM facture WHERE type = 'AVV'"));
            }
            if ($race === 'same-key') {
                self::assertCount(3, array_column($results, 'invoice'));
                self::assertCount(1, array_unique(array_column($results, 'invoice')));
            } elseif ($race === 'different-keys') self::assertCount(1, array_column($results, 'invoice'));
            elseif ($race === 'last-clients') {
                self::assertCount(3, array_column($results, 'invoice'));
                self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM user WHERE tournee_id = ?', [$fixture['reseller']->getTournee()->getId()]));
                self::assertSame(1, (int) $db->fetchOne('SELECT completed FROM tournee WHERE id = ?', [$fixture['reseller']->getTournee()->getId()]));
                self::assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM field_sale_invoice WHERE visit_completed = 1'));
            }
        } finally {
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop();
            $manager->getConnection()->close();
            $manager->close();
            if (preg_match('/^symboost_audit_test_[a-f0-9]{12}$/D', $database)) $admin->executeStatement('DROP DATABASE '.$admin->quoteIdentifier($database));
            $admin->close();
        }
    }

    public static function races(): iterable
    {
        foreach (['same-key', 'different-keys', 'monthly', 'last-clients', 'standalone-same-key', 'standalone-different-keys', 'standalone-monthly', 'gift-same-key'] as $race) yield $race => [$race];
    }
}
