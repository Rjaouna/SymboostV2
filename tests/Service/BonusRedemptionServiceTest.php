<?php

namespace App\Tests\Service;

use App\Entity\SimType;
use App\Repository\SimTypeRepository;
use App\Service\BonusRedemptionService;
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class BonusRedemptionServiceTest extends TestCase
{
    public function testCustomTypesUseTheProfileDiscountAndFreezeTheSpentValue(): void
    {
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($manager);
        $fixture = AsyncUiEnvironment::seed($manager);
        $user = $fixture['reseller']->setTotalBonus('50.00');
        $fixture['quota']->setDiscountPercentage('20');
        $type = (new SimType())->setNom('Forfait Découverte 25')->setPrix('3.00')->setQuotaLimit($fixture['quota'], 10);
        $user->usageFor($type, true)->setUsed(2);
        $manager->persist($type);
        $manager->flush();
        $repository = $this->createMock(SimTypeRepository::class);
        $repository->method('find')->willReturn($type);
        $repository->method('findCatalogWithQuotas')->willReturn([$type]);
        $service = new BonusRedemptionService($manager, $repository);
        self::assertSame(1200, $service->getCatalog($user)[0]['bundleCostCents']);
        $result = $service->redeem($user, [['typeId' => $type->getId(), 'quantity' => 1, 'price' => '0.01']]);
        self::assertSame(['balanceCents' => 3800, 'redeemedBundles' => 1], $result);
        self::assertSame('38.00', $user->getTotalBonus());
        self::assertSame(1, $user->usageFor($type)->getUsed());
        self::assertSame(1, $user->usageFor($type)->getBonusChapelets());
        self::assertSame(1200, $user->usageFor($type)->getBonusTtcCents());
        $fixture['quota']->setDiscountPercentage('0');
        $type->setPrix('99.00');
        $manager->flush();
        $manager->clear();
        $saved = $manager->find(\App\Entity\User::class, $user->getId());
        self::assertSame(1200, $saved->usageFor($type)->getBonusTtcCents());
    }

    public function testAnEmptyOrMalformedSelectionNeverStartsATransaction(): void
    {
        $manager = $this->createMock(\Doctrine\ORM\EntityManagerInterface::class);
        $manager->expects(self::never())->method('wrapInTransaction');
        $service = new BonusRedemptionService($manager, $this->createMock(SimTypeRepository::class));
        foreach ([[], [['typeId' => 1, 'quantity' => -1]], [['typeId' => 1, 'quantity' => 1.5]], [['typeId' => 1, 'quantity' => 10001]]] as $items) {
            try { $service->redeem(new \App\Entity\User(), $items); self::fail('Invalid exchange accepted'); } catch (\DomainException) { self::assertTrue(true); }
        }
    }
}
