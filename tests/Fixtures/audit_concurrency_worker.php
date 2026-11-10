<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Entity\{Bonus, Chapelet, Commande, Limitation, SimType, User};
use App\Service\{BonusLedger, BonusRedemptionService, BundleReservation, OrderNumberingService, TourTariffManager};
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;

$parameters = json_decode(base64_decode((string) getenv('AUDIT_WORKER_DB')), true, flags: JSON_THROW_ON_ERROR);
if (!preg_match('/^symboost_audit_test_[a-f0-9]{12}$/D', $parameters['dbname'] ?? '') || !in_array($parameters['host'] ?? '', ['localhost', '127.0.0.1'], true)) exit(2);
$manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection($parameters));
while (microtime(true) < (float) $argv[4]) usleep(1000);
try {
    if ($argv[1] === 'invoice') {
        $result = SurpriseGiftEnvironment::invoices($manager)->generateSalesInvoicesForMonth(new DateTimeImmutable());
        echo json_encode(['generated' => $result]);
    } elseif ($argv[1] === 'bonus-cancel') {
        $bonus = $manager->find(Bonus::class, (int) $argv[3]);
        $cancelled = (new BonusLedger($manager))->cancel($bonus, null);
        echo json_encode(['cancelled' => $cancelled]);
    } elseif ($argv[1] === 'bonus-spend') {
        $user = $manager->find(User::class, (int) $argv[2]);
        $repository = new App\Repository\SimTypeRepository(SurpriseGiftEnvironment::registry($manager));
        $type = $repository->findOneBy(['code' => 'cartesim05']);
        (new BonusRedemptionService($manager, $repository))->redeem($user, [['typeId' => $type->getId(), 'quantity' => 1]]);
        echo json_encode(['spent' => true]);
    } elseif ($argv[1] === 'tier') {
        (new TourTariffManager($manager))->save((new Limitation())->setTypeCarte($manager->find(SimType::class, (int) $argv[3])), 5, 1.00);
        echo json_encode(['saved' => true]);
    } else {
        $user = $manager->find(User::class, (int) $argv[2]);
        $bundle = $manager->find(Chapelet::class, (int) $argv[3]);
        (new BundleReservation($manager))->run($user, $bundle, function (array $cards) use ($manager, $user, $bundle): void {
            $bundle->setReserved(true);
            foreach ($cards as $card) $card->setReserved(true)->setPurchasedBy($user)->setUser($user);
            $manager->persist((new Commande())->setNumero((new OrderNumberingService($manager->getConnection()))->nextNumber())
                ->setUser($user)->setCodeClient($user->getCodeClient())->setTypeSim($bundle->getTypeCartes())->setSimType($bundle->getTypeCartes()->getNom())
                ->setQte(count($cards))->setQtevalidee(count($cards))->setTotal('12.35')->setMontantHt(12.35)->setStatus('validee'));
            usleep(150000);
        });
        echo json_encode(['reserved' => true]);
    }
} catch (DomainException) { echo json_encode(['denied' => true]); }
catch (Throwable $error) { echo json_encode(['error' => get_class($error), 'message' => $error->getMessage()]); exit(2); }
finally { $manager->getConnection()->close(); }
