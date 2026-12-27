<?php

namespace App\Tests\Service;

use App\Entity\{Commande, Commercial, Tournee, Zone};
use App\Repository\CommandeRepository;
use App\Service\OrderChannelWorkspace;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class OrderChannelWorkspaceTest extends TestCase
{
    public function testZoneLinksAcceptPrefixedAndNumericIds(): void
    {
        self::assertSame(9, OrderChannelWorkspace::zoneId('z9'));
        self::assertSame(9, OrderChannelWorkspace::zoneId('9'));
        self::assertNull(OrderChannelWorkspace::zoneId('z0'));
        self::assertNull(OrderChannelWorkspace::zoneId('z9invalid'));
    }

    public function testChannelZoneAndHtRespectTourAndCancellation(): void
    {
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($manager);
        $client = SurpriseGiftEnvironment::reseller($manager, 'orders@example.test');
        $home = (new Zone())->setCodeZone('LIL')->setNom('Lille');
        $tourZone = (new Zone())->setCodeZone('RBG')->setNom('Roubaix');
        $client->setCodeZone($home);
        $commercial = (new Commercial())->setNom('Test')->setEmail('seller@example.test');
        $tour = (new Tournee())->setCommercial($commercial)->setZone($tourZone)->setCompleted(false)->setStatus('pending');
        foreach ([$home, $tourZone, $commercial, $tour] as $entity) $manager->persist($entity);
        foreach ([
            ['ONLINE', Commande::CANAL_CLIENT, null, 'validee', '12.00'],
            ['FIELD', Commande::CANAL_TERRAIN, $tour, 'validee', '10.00'],
            ['CANCELLED', Commande::CANAL_COMPTOIR, null, 'annulee', '10.00'],
        ] as [$number, $channel, $fieldTour, $status, $total]) {
            $order = (new Commande())->setNumero($number)->setCodeClient($client->getCodeClient())->setUser($client)
                ->setQte(1)->setTotal($total)->setMontantHt(10)->setQtevalidee(1)->setStatus($status)
                ->setSimType('Test')->setCanalVente($channel)->setFieldTour($fieldTour);
            $manager->persist($order);
        }
        $manager->flush();
        $manager->clear();
        $repository = new CommandeRepository(SurpriseGiftEnvironment::registry($manager));
        $workspace = new OrderChannelWorkspace($repository);
        $overview = $workspace->overview();
        self::assertSame(1, $overview['symboost']['count']);
        self::assertSame(1000, $overview['symboost']['ht']);
        self::assertSame(1000, $overview['local']['ht']);
        self::assertSame(1, $overview['local']['zones']['z'.$tourZone->getId()]['count']);
        $filters = ['channelGroup' => 'local', 'zone' => $tourZone->getId()];
        self::assertSame(1, $repository->countForOperations($filters));
        self::assertSame(1000, $workspace->filteredHt($filters, 1));
        self::assertSame('FIELD', $repository->findForOperations($filters, 10, 0)[0]->getNumero());
    }
}
