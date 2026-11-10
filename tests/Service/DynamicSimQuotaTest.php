<?php

namespace App\Tests\Service;

use App\Entity\{Commande, Facture, SimType, User};
use App\Repository\{FactureRepository, SimTypeRepository, SymaBusinessConfigRepository};
use App\Service\{BonusRedemptionService, InvoiceGenerationReadiness, InvoiceNumberingService, InvoiceService, OrderNumberingService, ResellerOrderCart, ResellerOrderService, SimOrderAvailability, SimUsageUpdater};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class DynamicSimQuotaTest extends TestCase
{
    private \Doctrine\ORM\EntityManager $manager;
    private array $fixture;
    protected function setUp(): void
    {
        $this->manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($this->manager);
        $this->fixture = AsyncUiEnvironment::seed($this->manager);
    }
    private function type(string $name, int $limit, string $price = '3.00'): SimType
    {
        $type = (new SimType())->setNom($name)->setPrix($price)->setQuotaLimit($this->fixture['quota'], $limit);
        $this->manager->persist($type);
        $this->manager->flush();
        return $type;
    }
    private function orders(): ResellerOrderService
    {
        $availability = new SimOrderAvailability();
        return new ResellerOrderService($this->manager, new ResellerOrderCart(), $availability, new SimUsageUpdater($this->manager, $availability), new OrderNumberingService($this->manager->getConnection()));
    }
    private function invoices(): InvoiceService
    {
        $config = $this->createMock(SymaBusinessConfigRepository::class);
        $config->method('findOneBy')->willReturn($this->fixture['config']);
        return new InvoiceService($this->manager, new InvoiceGenerationReadiness($this->createMock(SimTypeRepository::class)),
            $this->createMock(FactureRepository::class), new InvoiceNumberingService($this->manager->getConnection(), $config));
    }
    private function bonuses(SimType $type): BonusRedemptionService
    {
        $repository = $this->createMock(SimTypeRepository::class);
        $repository->method('find')->willReturn($type);
        return new BonusRedemptionService($this->manager, $repository);
    }

    public function testAnyTypeCanBeOrderedWithItsOwnLimitAndDiscountAndHistoryIsFrozen(): void
    {
        $type = $this->type('Nouveau forfait 25', 2);
        $other = $this->type('Nouveau forfait 35', 1, '7.00');
        self::assertNotSame($type->getCode(), $other->getCode());
        self::assertMatchesRegularExpression('/^SIM-[A-F0-9]{32}$/D', $type->getCode());
        $this->fixture['quota']->setDiscountPercentage('20');
        $this->manager->flush();
        $input = ['quantities' => [$type->getId() => 2, $other->getId() => 1], 'discountPercentage' => 100, 'price' => '0.01'];
        $order = $this->orders()->create($this->fixture['reseller'], $input, str_repeat('f', 32));
        self::assertSame('52.00', $order->getTotal());
        self::assertSame([240, 560], $order->getRequestedItems()->map(fn ($item) => $item->getUnitPriceCents())->toArray());
        self::assertSame([2000, 2000], $order->getRequestedItems()->map(fn ($item) => $item->getDiscountBasisPoints())->toArray());
        self::assertSame(0, (new SimOrderAvailability())->getRemainingChapelets($this->fixture['reseller'], $type));
        $type->setNom('Nouveau nom')->setPrix('999.00');
        $this->fixture['quota']->setNom('Profil renommé')->setDiscountPercentage('50');
        $this->manager->flush();
        $invoice = new Facture();
        $this->invoices()->addSalesOrders($invoice, [$order]);
        self::assertSame(52.0, $invoice->getMontantTTC());
        self::assertStringContainsString('Nouveau forfait 25', $invoice->getLigneFactures()->first()->getDescription());
        self::assertStringContainsString('20,00 %', $invoice->getLigneFactures()->first()->getDescription());
        self::assertSame($order->getId(), $this->orders()->create($this->fixture['reseller'], $input, str_repeat('f', 32))->getId());
    }

    public function testAFreeOrderPersistsZeroPricesAndConsumesQuotaOnlyOnce(): void
    {
        $type = $this->type('Carte à zéro euro', 2, '0.00');
        $user = $this->fixture['reseller'];
        $input = ['quantities' => [$type->getId() => 2]];
        $token = str_repeat('0', 32);
        $order = $this->orders()->create($user, $input, $token);

        self::assertSame('0.00', $order->getTotal());
        self::assertSame(0.0, $order->getMontantHt());
        self::assertSame(10, $order->getQte());
        self::assertSame(0, $order->getRequestedItems()->first()->getUnitPriceCents());
        self::assertSame(0, $order->getRequestedItems()->first()->getBaseUnitPriceCents());
        self::assertSame($order->getId(), $this->orders()->create($user, $input, $token)->getId());
        self::assertSame(2, $user->usageFor($type)->getUsed());
        self::assertSame('0.00', $this->manager->getConnection()->fetchOne('SELECT total FROM commande WHERE id = ?', [$order->getId()]));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Quota épuisé');
        $this->orders()->create($user, ['quantities' => [$type->getId() => 1]]);
    }

    public function testUnconfiguredTypesAndGiftTypesCannotBypassTheOrderQuota(): void
    {
        $type = (new SimType())->setNom('Type sans autorisation')->setPrix('3.00');
        $this->manager->persist($type);
        $this->manager->flush();
        $availability = new SimOrderAvailability();
        self::assertSame('Quota non attribué pour ce type', $availability->option($this->fixture['reseller'], $type)['reason']);
        $type->setQuotaLimit($this->fixture['quota'], 20)->setGiftOnly(true);
        $this->fixture['quota']->setDiscountPercentage('20');
        $this->manager->flush();
        self::assertSame(0, $availability->option($this->fixture['reseller'], $type)['discountBasisPoints']);
        try { $this->orders()->create($this->fixture['reseller'], ['quantities' => [$type->getId() => 1]]); self::fail('Gift ordered normally'); }
        catch (\DomainException $exception) { self::assertStringContainsString('cadeaux', $exception->getMessage()); }
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande_item'));
    }

    public function testTheLockedReadSeesConsumptionInsertedAfterTheCatalogWasLoaded(): void
    {
        $type = $this->type('Forfait indépendant', 2);
        $userId = $this->fixture['reseller']->getId();
        $typeId = $type->getId();
        $this->manager->clear();
        $user = $this->manager->find(User::class, $userId);
        $type = $this->manager->find(SimType::class, $typeId);
        self::assertSame(2, (new SimOrderAvailability())->getRemainingChapelets($user, $type));
        $this->manager->getConnection()->insert('user_sim_usage', ['user_id' => $userId, 'sim_type_id' => $typeId, 'used' => 2, 'bonus_chapelets' => 0, 'bonus_ttc_cents' => 0]);
        try { $this->orders()->create($user, ['quantities' => [$typeId => 1]]); self::fail('Stale allowance was used'); }
        catch (\DomainException $exception) { self::assertStringContainsString('épuisé', $exception->getMessage()); }
    }

    public function testDiscountedBonusCreditKeepsItsValueAndIsInvoicedOnlyOnce(): void
    {
        $type = $this->type('Forfait bonus 25', 10);
        $user = $this->fixture['reseller']->setTotalBonus('50.00');
        $this->fixture['quota']->setDiscountPercentage('20');
        $this->manager->flush();
        $this->bonuses($type)->redeem($user, [['typeId' => $type->getId(), 'quantity' => 1]]);
        self::assertSame('38.00', $user->getTotalBonus());
        $type->setPrix('99.00');
        $this->fixture['quota']->setDiscountPercentage('0');
        $this->manager->flush();
        $invoices = $this->invoices();
        self::assertTrue($invoices->generateInvoiceForUser($user));
        self::assertTrue($invoices->generateInvoiceForUser($user));
        $credits = $this->manager->createQuery('SELECT f FROM App\Entity\Facture f WHERE f.type = :type')->setParameter('type', 'AVV')->getResult();
        self::assertCount(1, $credits);
        self::assertSame(-12.0, $credits[0]->getMontantTTC());
        self::assertSame(-10.0, $credits[0]->getMontantHT());
        self::assertSame(5, $credits[0]->getLigneFactures()->first()->getQuantite());
        self::assertSame(0, $user->usageFor($type)->getBonusChapelets());
    }

    public function testInsufficientBonusDoesNotChangeTheBalanceOrPendingCredits(): void
    {
        $type = $this->type('Forfait bonus', 10);
        $user = $this->fixture['reseller']->setTotalBonus('20.00');
        $this->fixture['quota']->setDiscountPercentage('20');
        $this->manager->flush();
        $service = $this->bonuses($type);
        $service->redeem($user, [['typeId' => $type->getId(), 'quantity' => 1]]);
        try { $service->redeem($user, [['typeId' => $type->getId(), 'quantity' => 1]]); self::fail('Insufficient bonus spent'); }
        catch (\DomainException) { self::assertSame('8.00', $this->manager->getConnection()->fetchOne('SELECT total_bonus FROM user WHERE id = ?', [$user->getId()])); }
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT bonus_chapelets FROM user_sim_usage WHERE user_id = ? AND sim_type_id = ?', [$user->getId(), $type->getId()]));
    }

    public function testAStaleBonusPriceIsRejectedBeforeSpendingAnyCredit(): void
    {
        $type = $this->type('Forfait bonus', 10);
        $user = $this->fixture['reseller']->setTotalBonus('20.00');
        $this->manager->flush();
        try { $this->bonuses($type)->redeem($user, [['typeId' => $type->getId(), 'quantity' => 1, 'expectedBundleCostCents' => 1200]]); self::fail('An unconfirmed price was charged'); }
        catch (\DomainException $exception) { self::assertStringContainsString('tarif a changé', $exception->getMessage()); }
        self::assertSame('20.00', $this->manager->getConnection()->fetchOne('SELECT total_bonus FROM user WHERE id = ?', [$user->getId()]));
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM user_sim_usage WHERE user_id = ? AND sim_type_id = ?', [$user->getId(), $type->getId()]));
    }

    public function testReadingAQuotaNeverSchedulesABonusAmountRewrite(): void
    {
        $type = $this->type('Forfait bonus consulté', 10);
        $user = $this->fixture['reseller'];
        $user->usageFor($type, true)->redeem(1, 1200);
        $this->manager->flush();
        $this->manager->clear();
        $user = $this->manager->find(User::class, $user->getId());
        $type = $this->manager->find(SimType::class, $type->getId());
        (new SimOrderAvailability())->getQuotaBalance($user, $type);
        $usage = $user->usageFor($type);
        self::assertSame(1200, $usage->getBonusTtcCents());
        $this->manager->getUnitOfWork()->computeChangeSets();
        self::assertSame([], $this->manager->getUnitOfWork()->getEntityChangeSet($usage));
    }

    public function testOneOrderCanContainMoreThanTwentyConfiguredTypes(): void
    {
        $types = [];
        for ($index = 1; $index <= 25; ++$index) {
            $type = (new SimType())->setNom('Forfait '.$index)->setPrix('3.00')->setQuotaLimit($this->fixture['quota'], 1);
            $this->manager->persist($type);
            $types[] = $type;
        }
        $this->manager->flush();
        $quantities = [];
        foreach ($types as $type) $quantities[$type->getId()] = 1;
        $order = $this->orders()->create($this->fixture['reseller'], ['quantities' => $quantities]);
        self::assertCount(25, $order->getRequestedItems());
        self::assertSame('375.00', $order->getTotal());
    }
}
