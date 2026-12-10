<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Entity\{Chapelet, Commande, Tournee, User};
use App\Repository\LimitationRepository;
use App\Service\{BundleReservation, FieldSalePricing, SimPricing, TourPricing};
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;

$parameters = json_decode(base64_decode((string) getenv('AUDIT_WORKER_DB')), true, flags: JSON_THROW_ON_ERROR);
if (!preg_match('/^symboost_audit_test_[a-f0-9]{12}$/D', $parameters['dbname'] ?? '') || !in_array($parameters['host'] ?? '', ['localhost', '127.0.0.1'], true)) exit(2);
$manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection($parameters));
while (microtime(true) < (float) $argv[5]) usleep(1000);
try {
    $client = $manager->find(User::class, (int) $argv[1]);
    $bundle = $manager->find(Chapelet::class, (int) $argv[2]);
    $tour = $manager->find(Tournee::class, (int) $argv[3]);
    $seller = $manager->find(User::class, (int) $argv[4]);
    $pricing = new FieldSalePricing($manager, new TourPricing(new LimitationRepository(SurpriseGiftEnvironment::registry($manager)), new SimPricing()), new SimPricing());
    $result = (new BundleReservation($manager))->run($client, $bundle, function (array $cards) use ($manager, $client, $bundle, $tour, $seller, $pricing): array {
        $quote = $pricing->quote($client, $tour, $bundle->getTypeCartes(), 0, count($cards));
        usleep(150000);
        $bundle->setReserved(true);
        foreach ($cards as $card) $card->setReserved(true)->setPurchasedBy($client)->setUser($client);
        $manager->persist((new Commande())->setNumero('GIFT-'.$bundle->getId())->setUser($client)->setCodeClient($client->getCodeClient())
            ->setTypeSim($bundle->getTypeCartes())->setSimType($bundle->getTypeCartes()->getNom())->setQte(count($cards))->setQtevalidee(count($cards))
            ->setTotal(number_format($quote['totalCents'] / 100, 2, '.', ''))->setMontantHt($quote['totalCents'] / 100)->setStatus('validee')
            ->setCanalVente(Commande::CANAL_TERRAIN)->setSoldBy($seller->getNomResponsable())->setFieldSeller($seller)
            ->setFieldTour($tour)->setFieldGift($quote['offered'])->setFieldReferenceCents($quote['referenceCents']));
        return ['offered' => $quote['offered']];
    });
    echo json_encode($result);
} catch (Throwable $error) { echo json_encode(['error' => get_class($error), 'message' => $error->getMessage()]); exit(2); }
finally { $manager->getConnection()->close(); }
