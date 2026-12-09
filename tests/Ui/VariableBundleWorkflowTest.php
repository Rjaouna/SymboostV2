<?php

namespace App\Tests\Ui;

use App\Entity\{CarteSim, Chapelet, Commande, Facture, PendingSimCards, Quota, SimType, SurpriseAppearance, SurpriseCampaign, User};
use App\Service\{BonusRedemptionService, CarteSimImportService, InvoiceService, OrderPreparationService, ResellerOrderCart, ResellerOrderService};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};
use Symfony\Component\Clock\MockClock;

final class VariableBundleWorkflowTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    private SimType $syma;
    private SimType $sfr;
    private User $reseller;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(false);
        static::getContainer()->set(\App\Service\StripeCheckoutGateway::class, new \App\Tests\Support\StripeTestGateway(true));
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->manager->getConnection();
        self::assertSame('pdo_sqlite', $connection->getParams()['driver']);
        self::assertTrue($connection->getParams()['memory'] ?? false);
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        $fixtures = SurpriseGiftEnvironment::manager($connection);
        $fixtures = new EntityManager($connection, $fixtures->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtures);
        $this->fixture = AsyncUiEnvironment::seed($fixtures);
        $quota = $this->manager->find(Quota::class, $this->fixture['quota']->getId())->setDiscountPercentage('20.00');
        $this->reseller = $this->manager->find(User::class, $this->fixture['reseller']->getId())->setTotalBonus('100.00');
        $this->syma = $this->manager->find(SimType::class, $this->fixture['types'][0]->getId())->setOperator('Syma Mobile')->setPrix('3.00');
        $this->sfr = (new SimType())->setNom('SFR Découverte')->setOperator('SFR')->setPrix('2.00')->setCardsPerBundle(10);
        $this->sfr->setQuotaLimit($quota, 20);
        $this->manager->persist($this->sfr);
        $this->manager->flush();
        $this->browser->loginUser($this->reseller);
    }

    private function quantities(): array { return [$this->syma->getId() => 2, $this->sfr->getId() => 3]; }

    private function mixedOrder(): Commande
    {
        return static::getContainer()->get(ResellerOrderService::class)->create($this->reseller, ['quantities' => $this->quantities()]);
    }

    public function testMixedOrderUsesEachFormatForTotalsQuotesAndConsumption(): void
    {
        $page = $this->browser->request('GET', '/user/commande/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-id="'.$this->sfr->getId().'"][data-cards-per-bundle="10"]');
        self::assertSelectorTextContains('[data-id="'.$this->sfr->getId().'"] .sb-order-product-format', '10 cartes SIM');
        $values = $page->filter('#order-step form')->form()->getPhpValues();
        $values['quantities'] = $this->quantities();
        $page = $this->browser->request('GET', '/user/commande/new', $values);
        self::assertSelectorTextContains('[data-order-form-target="previewCards"]', '40');
        self::assertSelectorTextContains('[data-order-form-target="previewTotal"]', '72,00');
        $values = $page->filter('#order-step form')->form(['confirmed' => '1'])->getPhpValues();
        // A forged client-side conditioning is ignored by server calculations.
        $values['cardsPerBundle'] = '1';
        $this->browser->request('POST', '/user/commande/new', $values, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        $response = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $order = $this->manager->getRepository(Commande::class)->findOneBy(['numero' => $response['orderNumber']]);
        self::assertSame(40, $order->getQte());
        self::assertSame(5, $order->getChapelets());
        self::assertSame('72.00', $order->getTotal());
        self::assertSame(60.0, $order->getMontantHt());
        $items = $order->getRequestedItems()->toArray();
        self::assertSame([5, 10], array_map(static fn ($item) => $item->getCardsPerBundle(), $items));
        self::assertSame([10, 30], array_map(static fn ($item) => $item->getQuantity(), $items));
        self::assertSame([2, 3], array_map(static fn ($item) => $item->getChapelets(), $items));
        $this->reseller = $this->manager->find(User::class, $this->reseller->getId());
        self::assertSame(3, $this->reseller->usageFor($this->manager->find(SimType::class, $this->sfr->getId()))->getUsed());
        $invoice = new Facture();
        static::getContainer()->get(InvoiceService::class)->addSalesOrders($invoice, [$order]);
        self::assertSame([10, 30], array_map(static fn ($line) => $line->getQuantite(), $invoice->getLigneFactures()->toArray()));
        self::assertSame(72.0, $invoice->getMontantTTC());
    }

    public function testQuotaTotalIsWeightedByTypeAndBonusUsesTenCardBundles(): void
    {
        // Resolve the endpoint from the rendered badge to avoid coupling its route name.
        $this->browser->request('GET', '/');
        $url = $this->browser->getCrawler()->filter('[data-controller~="reseller-quota"]')->attr('data-reseller-quota-url-value');
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        $snapshot = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(array_sum(array_map(static fn ($row) => $row['remaining'] * $row['cardsPerBundle'], $snapshot['rows'])), $snapshot['totalSimRemaining']);
        self::assertGreaterThan($snapshot['totalRemaining'] * 5, $snapshot['totalSimRemaining']);
        $this->reseller = $this->manager->find(User::class, $this->reseller->getId());
        $this->sfr = $this->manager->find(SimType::class, $this->sfr->getId());
        $catalog = static::getContainer()->get(BonusRedemptionService::class)->getCatalog($this->reseller);
        $sfr = array_values(array_filter($catalog, fn ($row) => $row['id'] === $this->sfr->getId()))[0];
        self::assertSame(10, $sfr['cardsPerBundle']);
        self::assertSame(1600, $sfr['bundleCostCents']);
        static::getContainer()->get(BonusRedemptionService::class)->redeem($this->reseller, [['typeId' => $this->sfr->getId(), 'quantity' => 1]]);
        self::assertSame('84.00', $this->reseller->getTotalBonus());
        self::assertSame(10, $this->reseller->usageFor($this->sfr)->getCardsPerBundle());
        self::assertTrue(static::getContainer()->get(InvoiceService::class)->generateInvoiceForUser($this->reseller));
        $credit = $this->manager->getRepository(Facture::class)->findOneBy(['type' => 'AVV']);
        self::assertSame(10, $credit->getLigneFactures()->first()->getQuantite());
        self::assertSame(-16.0, $credit->getMontantTTC());
    }

    private function stock(int $cards): Chapelet
    {
        $bundle = (new Chapelet())->setTypeCartes($this->sfr)->setReserved(false)->setCodeChapelet('02GBA999999991');
        $this->manager->persist($bundle);
        for ($i = 0; $i < $cards; ++$i) {
            $this->manager->persist((new CarteSim())->setType($this->sfr)->setChapelet($bundle)->setReserved(false)
                ->setSerialNumber('8999990000000'.str_pad((string) $i, 6, '0', STR_PAD_LEFT)));
        }
        $this->manager->flush();
        return $bundle;
    }

    public function testScannerPreparesTenCardsAndSnapshotsRemainStable(): void
    {
        $order = $this->mixedOrder();
        $bundle = $this->stock(10);
        $result = static::getContainer()->get(OrderPreparationService::class)->scanChapelet($this->reseller->getCodeClient(), $bundle, 'Test');
        self::assertCount(10, $result['cards']);
        self::assertSame(10, $order->getQtevalidee());
        $this->sfr->setCardsPerBundle(20); // Deliberate model-level change to prove frozen historical values.
        self::assertSame(10, $bundle->getCardsPerBundle());
        self::assertSame(10, $order->getRequestedItems()->last()->getCardsPerBundle());
        self::assertSame(5, $order->getChapelets());
    }

    public function testIncompleteTenCardBundleIsRejectedWithoutPreparingAnything(): void
    {
        $order = $this->mixedOrder();
        $bundle = $this->stock(9);
        try {
            static::getContainer()->get(OrderPreparationService::class)->scanChapelet($this->reseller->getCodeClient(), $bundle, 'Test');
            self::fail('An incomplete bundle was accepted');
        } catch (\DomainException $error) { self::assertStringContainsString('10 cartes', $error->getMessage()); }
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT qtevalidee FROM commande WHERE id = ?', [$order->getId()]));
    }

    public function testTenCardGiftCreatesMatchingDocumentsOutsideNormalQuota(): void
    {
        $clock = new MockClock('2026-11-08 12:00:00 UTC');
        $now = $clock->now();
        $campaign = (new SurpriseCampaign())->setName('Cadeau SFR')->setSimType($this->sfr)->setQuantity(2)->setUnitPriceCents(200)
            ->setAudience('all')->setStatus('live')->setStartsAt($now->modify('-1 hour'))->setEndsAt($now->modify('+1 hour'));
        $appearance = new SurpriseAppearance($campaign, $this->reseller, '2026-11-08', 0, $now->modify('-1 minute'), $now->modify('+9 minutes'), $now->modify('+4 minutes'), $now);
        $this->manager->persist($campaign);
        $this->manager->persist($appearance);
        $this->manager->flush();
        $win = SurpriseGiftEnvironment::service($this->manager, $clock)->claim($this->reseller, $appearance->getId());
        self::assertSame(20, $win->getQuantity());
        self::assertSame(2, $win->getChapelets());
        self::assertSame(10, $win->getCommande()->getCardsPerBundle());
        self::assertSame(20, $win->getInvoice()->getLigneFactures()->first()->getQuantite());
        self::assertSame(48.0, $win->getInvoice()->getMontantTTC());
        self::assertSame(-48.0, $win->getCreditNote()->getMontantTTC());
        self::assertNull($this->reseller->usageFor($this->sfr));
    }

    /** @dataProvider invalidSizes */
    public function testAdminCannotCreateAnInvalidConditioning(string $size): void
    {
        $this->browser->loginUser($this->fixture['admin']);
        $page = $this->browser->request('GET', '/sim/type/new');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['sim_type'] = array_replace($values['sim_type'], ['nom' => 'Conditionnement invalide', 'prix' => '2.00', 'cardsPerBundle' => $size]);
        $this->browser->request('POST', '/sim/type/new', $values);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#sim_type_cardsPerBundle.is-invalid');
        self::assertNull($this->manager->getRepository(SimType::class)->findOneBy(['nom' => 'Conditionnement invalide']));
    }

    public static function invalidSizes(): iterable
    {
        yield ['0']; yield ['1001']; yield ['-1']; yield ['1.5'];
    }

    public function testUsedTypeConditioningCannotBeChangedByForgedInput(): void
    {
        $this->browser->loginUser($this->fixture['admin']);
        $page = $this->browser->request('GET', '/sim/type/'.$this->syma->getId().'/edit');
        self::assertSelectorExists('#sim_type_cardsPerBundle[disabled]');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['sim_type']['cardsPerBundle'] = '10';
        $values['sim_type']['operator'] = (string) $this->manager->getRepository(\App\Entity\ChapeletCodeFormat::class)->findOneBy([])->getId();
        $this->browser->request('POST', '/sim/type/'.$this->syma->getId().'/edit', $values);
        self::assertResponseRedirects('/sim/type', 303);
        self::assertSame(5, $this->manager->find(SimType::class, $this->syma->getId())->getCardsPerBundle());
    }

    public function testAdminCreatesTenCardTypeAndCanEditUnusedFormat(): void
    {
        $this->browser->loginUser($this->fixture['admin']);
        $page = $this->browser->request('GET', '/sim/type/new');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $format = (new \App\Entity\ChapeletCodeFormat())->setNom('SFR')->setPrefixe('SFR')->setNombreChiffres(13);
        $this->manager->persist($format);
        $this->manager->flush();
        $values['sim_type'] = array_replace($values['sim_type'], ['nom' => 'Nouveau SFR', 'operator' => (string) $format->getId(), 'prix' => '2.00', 'cardsPerBundle' => '10']);
        $this->browser->request('POST', '/sim/type/new', $values);
        self::assertResponseRedirects('/sim/type', 303);
        $type = $this->manager->getRepository(SimType::class)->findOneBy(['nom' => 'Nouveau SFR']);
        self::assertSame('SFR', $type->getOperator());
        self::assertSame(10, $type->getCardsPerBundle());
        self::assertNotEmpty($type->getCode());
        $id = $type->getId();
        $page = $this->browser->request('GET', '/sim/type/'.$id.'/edit');
        self::assertSelectorNotExists('#sim_type_cardsPerBundle[disabled]');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['sim_type']['cardsPerBundle'] = '20';
        $this->browser->request('POST', '/sim/type/'.$id.'/edit', $values);
        self::assertResponseRedirects('/sim/type', 303);
        self::assertSame(20, $this->manager->find(SimType::class, $id)->getCardsPerBundle());
    }

    public function testStaleQuoteCannotOrderADifferentFormatAtTheSameUnitPrice(): void
    {
        $cart = static::getContainer()->get(ResellerOrderCart::class);
        $availability = static::getContainer()->get(\App\Service\SimOrderAvailability::class);
        $input = ['quantities' => [$this->sfr->getId() => 1]];
        $quote = $cart->quote($cart->select($input, [$availability->option($this->reseller, $this->sfr)]));
        $this->sfr->setCardsPerBundle(20);
        $this->manager->flush();
        $this->expectException(\DomainException::class);
        static::getContainer()->get(ResellerOrderService::class)->create($this->reseller, $input, expectedQuote: $quote);
    }

    public function testEmptyUsageAdoptsNewFormatButConsumedHistoryCannotBeReinterpreted(): void
    {
        $usage = $this->reseller->usageFor($this->sfr, true);
        $this->sfr->setCardsPerBundle(20);
        $usage->consume(1);
        self::assertSame(20, $usage->getCardsPerBundle());
        $this->sfr->setCardsPerBundle(10);
        $this->expectException(\DomainException::class);
        $usage->redeem(1, 1600);
    }

    public function testStockApiCreatesExactlyTenCards(): void
    {
        $this->browser->loginUser($this->fixture['admin']);
        $page = $this->browser->request('GET', '/scan-chapelet');
        $token = $page->filter('[data-stock-scanner-token-value]')->attr('data-stock-scanner-token-value');
        $this->browser->jsonRequest('POST', '/api/scan-chapelet', ['codeChapelet' => '02GBA999999993', 'typeCarteId' => $this->sfr->getId()], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(201);
        $data = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(10, $data['chapelet']['cardCount']);
        self::assertCount(10, $data['cartes']);
        $bundle = $this->manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => '02GBA999999993']);
        self::assertSame(10, $bundle->getCardsPerBundle());
        self::assertSame(10, $this->manager->getRepository(CarteSim::class)->count(['chapelet' => $bundle]));
    }

    public function testCsvSupportsTenCardLotsAndRejectsCapacityOverflow(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sb-bundle-csv-');
        try {
            $rows = [];
            for ($i = 0; $i < 10; ++$i) $rows[] = '8999991000000'.str_pad((string) $i, 6, '0', STR_PAD_LEFT).';02GBA999999992';
            file_put_contents($path, implode("\n", $rows));
            $result = static::getContainer()->get(CarteSimImportService::class)->importFromCsvWithSimType($path, $this->sfr);
            self::assertSame([], $result->errors);
            self::assertSame(10, $this->manager->getRepository(PendingSimCards::class)->count(['type' => $this->sfr]));
            file_put_contents($path, '8999991000000000011;02GBA999999992');
            $result = static::getContainer()->get(CarteSimImportService::class)->importFromCsvWithSimType($path, $this->sfr);
            self::assertNotEmpty($result->errors);
            self::assertSame(10, $this->manager->getRepository(PendingSimCards::class)->count(['type' => $this->sfr]));
        } finally { unlink($path); }
    }
}
