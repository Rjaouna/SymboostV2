<?php

namespace App\Tests\Service;

use App\Entity\{Commande, Commercial, Facture, Tournee, Zone};
use App\Repository\FactureRepository;
use App\Service\InvoiceChannelWorkspace;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class InvoiceChannelWorkspaceTest extends TestCase
{
    public function testChannelsZonesAndUnlinkedHistory(): void
    {
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($manager);
        $client = SurpriseGiftEnvironment::reseller($manager, 'billing@example.test');
        $zone = (new Zone())->setCodeZone('LIL')->setNom('Lille');
        $other = (new Zone())->setCodeZone('RBG')->setNom('Roubaix');
        $client->setCodeZone($zone);
        $commercial = (new Commercial())->setNom('Test')->setEmail('seller@example.test');
        $manager->persist($commercial);
        $tour = (new Tournee())->setCommercial($commercial)->setZone($other)->setCompleted(false)->setStatus('pending');
        $manager->persist($zone);
        $manager->persist($other);
        $manager->persist($tour);
        $invoices = [];
        foreach ([
            ['ONLINE', Commande::CANAL_CLIENT, null],
            ['LOCAL', Commande::CANAL_TERRAIN, $tour],
            ['MIXED', Commande::CANAL_CLIENT, null],
            ['MIXED', Commande::CANAL_COMPTOIR, null],
            ['MULTIZONE', Commande::CANAL_TERRAIN, $tour],
            ['MULTIZONE', Commande::CANAL_TERRAIN, null],
        ] as $entry) {
            [$ref, $channel, $fieldTour] = $entry;
            $order = (new Commande())->setNumero($ref.'-'.uniqid())->setCodeClient($client->getCodeClient())->setUser($client)->setQte(1)
                ->setTotal(12)->setMontantHt(10)->setQtevalidee(1)->setStatus('validee')->setSimType('Test')
                ->setCanalVente($channel)->setFieldTour($fieldTour);
            $manager->persist($order);
            $invoice = $invoices[$ref] ??= (new Facture())->setNumeroFacture($ref)->setClient($client)
                ->setType('FAC')->setMontantHT(10)->setMontantTVA(2)->setMontantTTC(12)->setStatutPaiement('Non payé')->setModePaiement('Non défini');
            $invoice->addOrder($order);
            $manager->persist($invoice);
        }
        $manager->persist((new Facture())->setNumeroFacture('HISTORY')->setClient($client)->setType('AVV')->setMontantHT(-2)->setMontantTVA(0)->setMontantTTC(-2)->setStatutPaiement('Imputé')->setModePaiement('Bonus'));
        $manager->flush();
        $manager->clear();
        $workspace = new InvoiceChannelWorkspace(new FactureRepository(SurpriseGiftEnvironment::registry($manager)));
        $root = $workspace->build();
        self::assertSame(2, $root['channels']['symboost']['count']);
        self::assertSame(3, $root['channels']['local']['count']);
        self::assertSame(1, $root['channels']['unknown']['count']);
        self::assertSame(1, $root['channels']['symboost']['mixed']);
        $local = $workspace->build('local');
        self::assertSame('Roubaix', $local['zones']['z'.$other->getId()]['label']);
        self::assertSame(1, $local['zones']['z'.$other->getId()]['shared']);
        self::assertSame(2, $local['zones']['z'.$zone->getId()]['shared']);
        self::assertCount(1, $workspace->build('local', 'z'.$zone->getId(), 'MULTIZONE')['documents']);
        $filtered = $workspace->build('local', 'z'.$other->getId(), 'LOCAL');
        self::assertCount(1, $filtered['documents']);
        self::assertSame('LOCAL', $filtered['documents'][0]->getNumeroFacture());
    }
}
