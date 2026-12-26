<?php

namespace App\Tests\Service;

use App\Entity\{Chapelet, Commande, Facture};
use App\Service\{CommercialAccess, CommercialOrderPicking, CommercialVisitCompletion, OrderPreparationService, TourneeHistoryRecorder};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CommercialOrderPickingTest extends TestCase
{
    public function testOnlyAssignedOrdersCanBeScannedAndCompleted(): void
    {
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($manager);
        $fixture = AsyncUiEnvironment::seed($manager);
        $seller = $manager->createQuery('SELECT u FROM App\\Entity\\User u WHERE u.email = :email')
            ->setParameter('email', 'commercial-ajax@example.test')->getSingleResult();
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($seller);
        $security->method('isGranted')->willReturn(false);
        $picking = new CommercialOrderPicking($manager, new CommercialAccess($security), new OrderPreparationService($manager),
            new CommercialVisitCompletion($manager, new TourneeHistoryRecorder($manager)));
        $orders = $picking->orders($seller);
        self::assertCount(2, $orders);
        self::assertSame(2, $picking->count($seller));
        $bundle = $manager->createQuery('SELECT c FROM App\\Entity\\Chapelet c WHERE c.codeChapelet = :code')
            ->setParameter('code', '02GBA000000001')->getSingleResult();
        $picking->scan($orders[0], $seller, $bundle);
        self::assertSame('validee', $orders[0]->getStatus());
        self::assertCount(1, $picking->orders($seller));
        self::assertSame(1, $picking->count($seller));
        self::assertSame($fixture['tour'], $fixture['reseller']->getTournee());
        $seller->setCommercialModules(['tournees']);
        $this->expectException(AccessDeniedException::class);
        $picking->assertAccess($orders[1], $seller);
    }

    public function testNewAndHistoricalPricesRemainDistinct(): void
    {
        $order = (new Commande())->setCanalVente(Commande::CANAL_CLIENT)->setTotal('12.00');
        self::assertSame(1000, $order->getDisplayHtCents());
        $order->setPriceBasis('ht');
        self::assertSame(1200, $order->getDisplayHtCents());
    }
}
