<?php

namespace App\Tests\Service;

use App\Entity\{CarteSim, Chapelet, Commande, Facture, SimType};
use App\Repository\{FactureRepository, SymaBusinessConfigRepository};
use App\Service\{CommercialDeliverySummary, InvoiceGenerationReadiness, InvoiceNumberingService, InvoiceService, OrderNumberingService, OrderPreparationService, ResellerOrderCart, ResellerOrderService, SimOrderAvailability, SimUsageUpdater};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;

final class GroupedResellerOrderTest extends TestCase
{
    private EntityManager $manager;
    private array $fixture;
    private ResellerOrderService $orders;

    protected function setUp(): void
    {
        $this->manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($this->manager);
        $this->fixture = AsyncUiEnvironment::seed($this->manager);
        // Existing orders must not take the stock intended for this test's new order.
        $this->manager->getConnection()->executeStatement("UPDATE commande SET status = 'annulee'");
        $availability = new SimOrderAvailability();
        $this->orders = new ResellerOrderService($this->manager, new ResellerOrderCart(), $availability,
            new SimUsageUpdater($this->manager, $availability), new OrderNumberingService($this->manager->getConnection()));
    }

    protected function tearDown(): void { $this->manager->getConnection()->close(); }

    private function input(array $quantities = [0 => 1, 1 => 1]): array
    {
        $input = ['types' => [], 'quantities' => []];
        foreach ($quantities as $index => $quantity) {
            $id = $this->fixture['types'][$index]->getId();
            $input['types'][] = (string) $id;
            $input['quantities'][$id] = $quantity;
        }
        return $input;
    }

    private function create(array $quantities = [0 => 1, 1 => 1], ?string $token = null): Commande
    {
        return $this->orders->create($this->fixture['reseller'], $this->input($quantities), $token);
    }

    public function testPositiveQuantitiesSelectProductsAndZeroQuantitiesDoNotConsumeQuota(): void
    {
        $input = $this->input([0 => 2, 1 => 3, 2 => 0]);
        unset($input['types']);
        $before = $this->fixture['reseller']->usageFor($this->fixture['types'][2])->getUsed();
        $order = $this->orders->create($this->fixture['reseller'], $input);
        self::assertCount(2, $order->getRequestedItems());
        self::assertSame(25, $order->getQte());
        self::assertSame('61.75', $order->getTotal());
        self::assertSame($before, $this->fixture['reseller']->usageFor($this->fixture['types'][2])->getUsed());
    }

    public function testOneOrderPersistsEveryLineAndRetriesConsumeQuotaOnlyOnce(): void
    {
        $user = $this->fixture['reseller'];
        $before = [$user->usageFor($this->fixture['types'][0])->getUsed(), $user->usageFor($this->fixture['types'][1])->getUsed()];
        $token = str_repeat('a', 32);
        $order = $this->create([0 => 2, 1 => 3], $token);
        self::assertSame($order->getId(), $this->create([0 => 2, 1 => 3], $token)->getId());
        self::assertSame(3, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande'));
        self::assertCount(2, $order->getRequestedItems());
        self::assertSame(25, $order->getQte());
        self::assertSame('61.75', $order->getTotal());
        self::assertSame(51.46, $order->getMontantHt());
        self::assertNull($order->getTypeSim());
        self::assertSame([$before[0] + 2, $before[1] + 3], [$user->usageFor($this->fixture['types'][0])->getUsed(), $user->usageFor($this->fixture['types'][1])->getUsed()]);
        $id = $order->getId();
        $this->manager->clear();
        $saved = $this->manager->find(Commande::class, $id);
        self::assertSame([10, 15], $saved->getRequestedItems()->map(fn ($i) => $i->getQuantity())->toArray());
        self::assertSame('Carte Sim 5 + Carte Sim 10', $saved->getProductSummary());
    }

    public function testAnInvalidSecondLineCreatesNothingAndDoesNotConsumeTheFirstQuota(): void
    {
        $connection = $this->manager->getConnection();
        $before = $connection->fetchOne('SELECT used FROM user_sim_usage WHERE user_id = ? AND sim_type_id = ?', [$this->fixture['reseller']->getId(), $this->fixture['types'][0]->getId()]);
        try { $this->create([0 => 1, 1 => 1000]); self::fail('The quota must be rechecked.'); }
        catch (\DomainException $error) { self::assertStringContainsString('Quota insuffisant', $error->getMessage()); }
        self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM commande'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM commande_item'));
        self::assertSame($before, $connection->fetchOne('SELECT used FROM user_sim_usage WHERE user_id = ? AND sim_type_id = ?', [$this->fixture['reseller']->getId(), $this->fixture['types'][0]->getId()]));
    }

    public function testSimilarlyNamedTypesHaveIndependentQuotas(): void
    {
        $alias = (new SimType())->setNom('Carte alternative 5')->setCode('alternative05')->setPrix('2.47');
        $alias->setQuotaLimit($this->fixture['quota'], 60);
        $this->manager->persist($alias);
        $this->manager->flush();
        $this->fixture['types'][] = $alias;
        $order = $this->create([0 => 60, 4 => 60]);
        self::assertCount(2, $order->getRequestedItems());
        self::assertSame(67, $this->fixture['reseller']->usageFor($this->fixture['types'][0])->getUsed());
        self::assertSame(60, $this->fixture['reseller']->usageFor($alias)->getUsed());
    }

    /** @dataProvider malformedInputs */
    public function testMalformedCartsAreRejected(array $input): void
    {
        $this->expectException(\DomainException::class);
        $this->orders->create($this->fixture['reseller'], $input);
    }

    public static function malformedInputs(): iterable
    {
        yield 'no product' => [['types' => []]];
        yield 'duplicate product' => [['types' => ['1', '1'], 'quantities' => [1 => 1]]];
        yield 'nested product' => [['types' => [['1']], 'quantities' => [1 => 1]]];
        yield 'negative quantity' => [['types' => ['1'], 'quantities' => [1 => -1]]];
        yield 'fractional quantity' => [['types' => ['1'], 'quantities' => [1 => '1.5']]];
        yield 'negative direct quantity' => [['quantities' => [1 => -1]]];
        yield 'fractional direct quantity' => [['quantities' => [1 => '1.5']]];
        yield 'nested direct quantity' => [['quantities' => [1 => ['1']]]];
        yield 'nested legacy type' => [['types' => ['1'], 'simType' => ['1']]];
    }

    private function stock(int $index, int $bundles = 1): Chapelet
    {
        for ($bundle = 0; $bundle < $bundles; ++$bundle) {
            $chapelet = (new Chapelet())->setCodeChapelet('GROUP-'.$index.'-'.$bundle)->setTypeCartes($this->fixture['types'][$index])
                ->setReserved(false)->setCreatedAt(new \DateTimeImmutable())->setUpdatedAt(new \DateTimeImmutable());
            $this->manager->persist($chapelet);
            for ($card = 0; $card < 5; ++$card) {
                $this->manager->persist((new CarteSim())->setSerialNumber('GROUP-'.$index.'-'.$bundle.'-'.$card)
                    ->setType($this->fixture['types'][$index])->setChapelet($chapelet)->setReserved(false));
            }
        }
        $this->manager->flush();
        return $chapelet;
    }

    public function testScanningCompletesTheMatchingProductBeforeValidatingTheWholeOrder(): void
    {
        $order = $this->create();
        $second = $this->stock(1);
        $first = $this->manager->createQuery('SELECT c FROM App\Entity\Chapelet c ORDER BY c.id ASC')->setMaxResults(1)->getSingleResult();
        $preparation = new OrderPreparationService($this->manager);
        $preparation->scanChapelet($order->getCodeClient(), $first, 'Test');
        self::assertSame('en_cours', $order->getStatus());
        self::assertSame(5, $order->getQtevalidee());
        self::assertSame([5, 0], $order->getRequestedItems()->map(fn ($i) => $i->getValidatedQuantity())->toArray());
        $preparation->scanChapelet($order->getCodeClient(), $second, 'Test');
        self::assertSame('validee', $order->getStatus());
        self::assertSame(10, $order->getQtevalidee());
        self::assertSame(10, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM lignes_commande'));
        self::assertTrue($first->isReserved());
        self::assertTrue($second->isReserved());
        try { $preparation->scanChapelet($order->getCodeClient(), $second, 'Test'); self::fail('Cannot scan twice.'); }
        catch (\DomainException) { self::assertSame(10, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM lignes_commande')); }
    }

    public function testACompletedTypeCannotBeReplacedByMoreOfAnotherType(): void
    {
        $order = $this->create();
        $preparation = new OrderPreparationService($this->manager);
        $bundles = $this->manager->createQuery('SELECT c FROM App\Entity\Chapelet c ORDER BY c.id ASC')->getResult();
        $preparation->scanChapelet($order->getCodeClient(), $bundles[0], 'Test');
        try { $preparation->scanChapelet($order->getCodeClient(), $bundles[1], 'Test'); self::fail('Type 5 is already prepared.'); }
        catch (\DomainException) {
            self::assertSame(5, (int) $this->manager->getConnection()->fetchOne('SELECT qtevalidee FROM commande WHERE id = ?', [$order->getId()]));
            self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT reserved FROM chapelet WHERE id = ?', [$bundles[1]->getId()]));
        }
    }

    public function testAutoPreparationRollsBackEveryLineWhenOneTypeIsOutOfStock(): void
    {
        $order = $this->create();
        try { (new OrderPreparationService($this->manager))->complete($order, 'Test'); self::fail('Type 10 has no stock.'); }
        catch (\DomainException) {
            self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM lignes_commande'));
            self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM carte_sim WHERE reserved = 1'));
            self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT qtevalidee FROM commande WHERE id = ?', [$order->getId()]));
        }
    }

    public function testAutoPreparationAfterIndividualScanOnlyAddsRemainingCardsAtTheOrderPrice(): void
    {
        $order = $this->create();
        $this->stock(1);
        $card = $this->manager->createQuery('SELECT c FROM App\Entity\CarteSim c ORDER BY c.id ASC')->setMaxResults(1)->getSingleResult();
        $preparation = new OrderPreparationService($this->manager);
        $preparation->scanCard($order->getCodeClient(), $card, 'Test');
        $this->fixture['types'][0]->setPrix('999.00');
        $this->manager->flush();
        $preparation->complete($order, 'Test');
        self::assertSame('validee', $order->getStatus());
        self::assertSame(10, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM lignes_commande'));
        self::assertSame(['2.47'], $this->manager->getConnection()->fetchFirstColumn('SELECT DISTINCT prix_unitaire FROM lignes_commande'));
    }

    public function testLegacySingleTypeInputAndPreparationStillWork(): void
    {
        $order = $this->orders->create($this->fixture['reseller'], ['simType' => $this->fixture['types'][0]->getId(), 'quantity' => 1]);
        self::assertSame($this->fixture['types'][0], $order->getTypeSim());
        self::assertSame(5, $order->getQte());
        $legacy = $this->manager->find(Commande::class, 1);
        $this->manager->refresh($legacy);
        $legacy->setStatus('en_attente');
        $this->manager->flush();
        (new OrderPreparationService($this->manager))->complete($legacy, 'Test');
        self::assertSame('validee', $legacy->getStatus());
        self::assertTrue($legacy->getRequestedItems()->isEmpty());
    }

    public function testInvoiceUsesSavedProductPricesAndTheSameTtcTotal(): void
    {
        $order = $this->create([0 => 2, 1 => 3]);
        $this->fixture['types'][0]->setPrix('999.00');
        $invoice = new Facture();
        $invoices = new InvoiceService($this->manager, $this->createMock(InvoiceGenerationReadiness::class),
            $this->createMock(FactureRepository::class), new InvoiceNumberingService($this->manager->getConnection(), $this->createMock(SymaBusinessConfigRepository::class)));
        $invoices->addSalesOrders($invoice, [$order]);
        self::assertCount(2, $invoice->getLigneFactures());
        self::assertSame(51.46, $invoice->getMontantHT());
        self::assertSame(10.29, $invoice->getMontantTVA());
        self::assertSame(61.75, $invoice->getMontantTTC());
        self::assertEqualsWithDelta($invoice->getMontantHT(), array_sum($invoice->getLigneFactures()->map(fn ($i) => $i->getMontantTotalHT())->toArray()), .000001);
        $legacy = $this->manager->find(Commande::class, 1);
        $invoices->addSalesOrders($invoice = new Facture(), [$legacy]);
        self::assertSame(12.35, $invoice->getMontantHT());
        self::assertSame(14.82, $invoice->getMontantTTC());
    }

    public function testDeliverySummaryCountsTheOrderOnceAndListsBothTypes(): void
    {
        $this->create();
        $summary = (new CommercialDeliverySummary($this->manager))->forClient($this->fixture['reseller'], $this->fixture['admin']);
        self::assertSame(1, $summary['orders']['count']);
        self::assertSame(10, $summary['orders']['remaining']);
        self::assertCount(2, $summary['orders']['items']);
    }
}
