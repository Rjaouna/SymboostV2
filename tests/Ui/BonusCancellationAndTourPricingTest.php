<?php

namespace App\Tests\Ui;

use App\Entity\{Bonus, Commande, Limitation, LignesCommande, SimType, Usage, User};
use App\Service\{BonusGrantService, BonusLedger, BonusRedemptionService, ResellerOrderService};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class BonusCancellationAndTourPricingTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->manager->getConnection();
        self::assertSame('pdo_sqlite', $connection->getParams()['driver']);
        self::assertTrue($connection->getParams()['memory'] ?? false);
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        $fixtures = SurpriseGiftEnvironment::manager($connection);
        $fixtures = new EntityManager($connection, $fixtures->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtures);
        $this->fixture = AsyncUiEnvironment::seed($fixtures);
        $this->user()->setTotalBonus('0.00'); $this->manager->flush();
        $this->browser->loginUser($this->fixture['admin']);
    }

    private function user(): User { return $this->manager->find(User::class, $this->fixture['reseller']->getId()); }
    private function type(): SimType { return $this->manager->find(SimType::class, $this->fixture['types'][0]->getId()); }
    private function balance(): string { return (string) $this->manager->getConnection()->fetchOne('SELECT total_bonus FROM user WHERE id = ?', [$this->fixture['reseller']->getId()]); }

    private function grant(int $amount = 20): Bonus
    {
        $bonus = (new Bonus())->setUser($this->user())->setValeur((string) $amount)->setMotif('Attribution test');
        static::getContainer()->get(BonusGrantService::class)->grant($bonus);
        return $bonus;
    }

    private function cancellationForm(int $id): array
    {
        $page = $this->browser->request('GET', '/management/bonus/'.$id);
        self::assertResponseIsSuccessful();
        return $page->filter('form[action="/management/bonus/'.$id.'"]')->form()->getPhpValues();
    }

    private function redeem(): void
    {
        static::getContainer()->get(BonusRedemptionService::class)->redeem($this->user(), [['typeId' => $this->type()->getId(), 'quantity' => 1]]);
    }

    public function testUnusedBonusCanBeCancelledOnceAndHistoryIsPreserved(): void
    {
        $id = $this->grant()->getId();
        $data = $this->cancellationForm($id);
        self::assertSelectorExists('[data-ajax-action-refresh-only-value="true"]');
        $this->browser->request('POST', '/management/bonus/'.$id, $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        self::assertSame('0.00', $this->balance());
        self::assertSame(1, $this->manager->getRepository(Bonus::class)->count([]));
        $bonus = $this->manager->find(Bonus::class, $id);
        self::assertNotNull($bonus->getCancelledAt());
        self::assertSame($this->fixture['admin']->getId(), $bonus->getCancelledBy()->getId());
        $this->browser->request('POST', '/management/bonus/'.$id, $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        self::assertSame('0.00', $this->balance());
        $this->browser->request('GET', '/management/bonus/');
        self::assertSelectorTextContains('[data-bonus-id="'.$id.'"]', 'Annulé');
        self::assertSelectorNotExists('[data-bonus-id="'.$id.'"] form');
    }

    public function testPartialConsumptionPreventsCancellationEvenAfterAddingAnotherBonus(): void
    {
        $id = $this->grant()->getId();
        $data = $this->cancellationForm($id);
        $this->redeem();
        $this->grant(50);
        self::assertSame('57.65', $this->balance());
        self::assertSame(1235, $this->manager->find(Bonus::class, $id)->getConsumedCents());
        $this->browser->request('GET', '/management/bonus/');
        self::assertSelectorNotExists('[data-bonus-id="'.$id.'"] form');
        self::assertSelectorTextContains('[data-bonus-id="'.$id.'"]', 'Partiellement utilisé');
        $this->browser->request('POST', '/management/bonus/'.$id, $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('57.65', $this->balance());
        self::assertNull($this->manager->getConnection()->fetchOne('SELECT cancelled_at FROM bonus WHERE id = ?', [$id]));
    }

    public function testFullyUsedBonusCannotBeCancelled(): void
    {
        $this->type()->setPrix('4.00'); $this->manager->flush();
        $id = $this->grant()->getId();
        $data = $this->cancellationForm($id);
        $this->redeem();
        self::assertSame('0.00', $this->balance());
        self::assertSame(2000, $this->manager->find(Bonus::class, $id)->getConsumedCents());
        $this->browser->request('POST', '/management/bonus/'.$id, $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(409);
    }

    public function testGrantsAreSpentOldestFirstAndAnUntouchedLaterGrantRemainsCancellable(): void
    {
        $first = $this->grant();
        $second = $this->grant(30);
        $this->redeem();
        self::assertSame(1235, $first->getConsumedCents());
        self::assertSame(0, $second->getConsumedCents());
        static::getContainer()->get(BonusLedger::class)->cancel($second, $this->manager->find(User::class, $this->fixture['admin']->getId()));
        self::assertSame('7.65', $this->balance());
    }

    public function testFailedRedemptionRollsBackTheWalletAndIndividualConsumptionTogether(): void
    {
        $id = $this->grant()->getId();
        try {
            $this->manager->wrapInTransaction(function (): void {
                static::getContainer()->get(BonusLedger::class)->spend($this->user(), 500);
                $this->manager->flush();
                throw new \RuntimeException('Simulated failure');
            });
            self::fail('The transaction should fail.');
        } catch (\RuntimeException $error) { self::assertSame('Simulated failure', $error->getMessage()); }
        self::assertSame('20.00', $this->balance());
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT consumed_cents FROM bonus WHERE id = ?', [$id]));
    }

    public function testExistingWelcomeBalanceIsSpentBeforeLaterGrants(): void
    {
        $this->user()->setTotalBonus('50.00'); $this->manager->flush();
        $bonus = $this->grant();
        $this->redeem();
        self::assertSame(0, $bonus->getConsumedCents());
        static::getContainer()->get(BonusLedger::class)->cancel($bonus, $this->manager->find(User::class, $this->fixture['admin']->getId()));
        self::assertSame('37.65', $this->balance());
    }

    public function testOldUnverifiableGrantsNeverBecomeCancellableFromWalletBalanceAlone(): void
    {
        $bonus = (new Bonus())->setUser($this->user())->setValeur('20')->setMotif('Ancien historique')->setUsed(false);
        $this->user()->setTotalBonus('100.00');
        $this->manager->persist($bonus); $this->manager->flush();
        $id = $bonus->getId();
        $this->browser->request('GET', '/management/bonus/');
        self::assertSelectorNotExists('[data-bonus-id="'.$id.'"] form');
        self::assertSelectorTextContains('[data-bonus-id="'.$id.'"]', 'Historique non détaillé');
        $this->expectException(\DomainException::class);
        static::getContainer()->get(BonusLedger::class)->cancel($this->manager->find(Bonus::class, $id), $this->manager->find(User::class, $this->fixture['admin']->getId()));
    }

    public function testCancellationRequiresCsrfAndAdministrativeAccess(): void
    {
        $id = $this->grant()->getId();
        $data = $this->cancellationForm($id);
        $this->browser->request('POST', '/management/bonus/'.$id, ['_token' => 'invalid'], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(403);
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->request('POST', '/management/bonus/'.$id, $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('20.00', $this->balance());
    }

    public function testDuplicateTierThresholdIsRejectedWithAVisibleFieldError(): void
    {
        $page = $this->browser->request('GET', '/limitation/new');
        $data = $page->filter('#main-content form')->form(['limitation[typeCarte]' => $this->type()->getId(), 'limitation[limite]' => '100', 'limitation[prix]' => '1.00']);
        $this->browser->submit($data);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#main-content', 'existe déjà');
        self::assertSame(1, $this->manager->getRepository(Limitation::class)->count([]));
    }

    public function testSameProductNamesAndOrphanedTiersRemainSeparateAndReadable(): void
    {
        $first = $this->type()->setNom('Même type')->setOperator('Syma');
        $second = (new SimType())->setNom('Même type')->setOperator('SFR')->setPrix('3');
        $this->manager->persist($second);
        $this->manager->persist((new Limitation())->setTypeCarte($second)->setLimite(5)->setPrix(1));
        $this->manager->persist((new Limitation())->setTypeCarte(null)->setLimite(10)->setPrix(1));
        $this->manager->flush();
        $this->browser->request('GET', '/limitation');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#tour-tariffs-'.$first->getId());
        self::assertSelectorExists('#tour-tariffs-'.$second->getId());
        self::assertSelectorExists('#tour-tariffs-orphan');
        self::assertSelectorTextContains('#main-content', 'Type non renseigné');
    }

    private function addTiers(): void
    {
        foreach ($this->manager->getRepository(Limitation::class)->findAll() as $tier) $this->manager->remove($tier);
        $type = $this->type()->setPrix('3.00');
        foreach ([[5, 1], [10, 2]] as [$threshold, $price]) $this->manager->persist((new Limitation())->setTypeCarte($type)->setLimite($threshold)->setPrix($price));
        $this->manager->flush();
    }

    private function tourScan(string $code): void
    {
        $id = $this->fixture['reseller']->getId();
        $page = $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$id.'214');
        $token = $page->filter('[data-delivery-scanner-token-value]')->attr('data-delivery-scanner-token-value');
        $this->browser->jsonRequest('POST', '/advinced/api/comptoir/'.$id, ['chapeletCode' => $code], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
    }

    public function testTierCrossingUsesTheSameAmountsOnTheOrderAndItsSimLines(): void
    {
        $this->addTiers();
        foreach ([2, 1] as $used) $this->manager->persist((new Usage())->setUser($this->user())->setType($this->type())->setConsomation($used));
        $this->manager->flush();
        $this->tourScan('02GBA000000001');
        $orders = $this->manager->getRepository(Commande::class)->findBy(['canalVente' => Commande::CANAL_TERRAIN], ['id' => 'ASC']);
        self::assertCount(1, $orders);
        self::assertSame('8.00', $orders[0]->getTotal());
        $snapshot = $orders[0]->getFieldTariff();
        self::assertSame([100, 200], array_column($snapshot['tiers'], 'unitPriceCents'));
        self::assertSame([2, 3], array_column($snapshot['tiers'], 'quantity'));
        $scan = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertSame($orders[0]->getNumero(), $scan['tariff']['orderNumber']);
        self::assertSame(800, $scan['tariff']['totalCents']);
        $lines = $this->manager->getRepository(LignesCommande::class)->findBy(['commande' => $orders[0]], ['id' => 'ASC']);
        self::assertSame(['1.00', '1.00', '2.00', '2.00', '2.00'], array_map(fn ($line) => $line->getPrixUnitaire(), $lines));
        $this->tourScan('02GBA000000002');
        $orders = $this->manager->getRepository(Commande::class)->findBy(['canalVente' => Commande::CANAL_TERRAIN], ['id' => 'ASC']);
        self::assertSame('13.00', $orders[1]->getTotal());
        $sum = (int) $this->manager->createQueryBuilder()->select('SUM(u.consomation)')->from(Usage::class, 'u')->getQuery()->getSingleScalarResult();
        self::assertSame(13, $sum);
        self::assertSame(3, $orders[1]->getFieldTariff()['catalogueQuantity']);
        foreach ($this->manager->getRepository(Limitation::class)->findAll() as $tier) $tier->setPrix(9);
        $this->type()->setPrix('12');
        $this->manager->flush();
        $this->manager->clear();
        $this->browser->request('GET', '/advinced/api/commandes/'.$this->fixture['reseller']->getId());
        self::assertResponseIsSuccessful();
        $sales = json_decode($this->browser->getResponse()->getContent(), true);
        $first = array_values(array_filter($sales, fn (array $sale): bool => $sale['id'] === $orders[0]->getId()))[0];
        self::assertSame($snapshot, $first['tariff']);
    }

    public function testTourTiersNeverChangeCounterOrdersOnlineOrdersOrBonusExchanges(): void
    {
        $this->addTiers();
        $this->user()->setTotalBonus('100.00');
        $this->user()->getQuotas()->setDiscountPercentage('20.00');
        $this->manager->flush();
        $id = $this->fixture['reseller']->getId();
        $page = $this->browser->request('GET', '/management/list/commande/comptoir/'.$id);
        $token = $page->filter('[data-legacy-scan-token-value]')->attr('data-legacy-scan-token-value');
        $this->browser->jsonRequest('POST', '/api/comptoir/'.$id, ['chapeletCode' => '02GBA000000001'], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        $counter = $this->manager->getRepository(Commande::class)->findOneBy(['canalVente' => Commande::CANAL_COMPTOIR]);
        self::assertSame('15.00', $counter->getTotal());
        $order = static::getContainer()->get(ResellerOrderService::class)->create($this->user(), ['quantities' => [$this->type()->getId() => 1]]);
        self::assertSame('12.00', $order->getTotal());
        $this->redeem();
        self::assertSame('88.00', $this->balance());
        self::assertSame(0, $this->manager->getRepository(Usage::class)->count([]));
    }

    public function testTierDisplayUsesCumulativeBoundsAndLookupUsesTheNextThreshold(): void
    {
        $this->addTiers();
        $repository = static::getContainer()->get(\App\Repository\LimitationRepository::class);
        self::assertSame(10, $repository->findLimitationWithUsage($this->type(), 5)->getLimite());
        self::assertNull($repository->findLimitationWithUsage($this->type(), 10));
        $this->browser->request('GET', '/limitation');
        self::assertSelectorTextContains('#main-content', 'Cartes 6 à 10');
        self::assertSelectorTextContains('#main-content', '5 SIM');
    }
}
