<?php

namespace App\Tests\Ui;

use App\Entity\{Bonus, CommandeItem, LignesCommande, PendingSimCards, Quota, SimType, SurpriseAppearance, SurpriseCampaign, Usage};
use App\Service\{OrderNumberingService, ResellerOrderCart, ResellerOrderService, SimOrderAvailability, SimTypeVisuals, SimUsageUpdater};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

final class DatabaseResetWorkflowTest extends WebTestCase
{
    private \Symfony\Bundle\FrameworkBundle\KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    private string $visualDirectory;
    private string $visualFilename;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->manager->getConnection();
        self::assertSame('pdo_sqlite', $connection->getParams()['driver']);
        self::assertTrue($connection->getParams()['memory'] ?? false);
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        self::assertSame(1, (int) $connection->fetchOne('PRAGMA foreign_keys'));
        $fixtureManager = SurpriseGiftEnvironment::manager($connection);
        $fixtureManager = new EntityManager($connection, $fixtureManager->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtureManager);
        $this->fixture = AsyncUiEnvironment::seed($fixtureManager);
        $clock = new MockClock('2026-11-08 12:00:00 UTC');
        $now = $clock->now();
        $campaign = (new SurpriseCampaign())->setName('Campagne avec un cadeau gagné')->setSimType($this->fixture['types'][0])
            ->setQuantity(1)->setUnitPriceCents(247)->setAudience('all')->setCompletedStep(4)->setMaxWinners(3)
            ->setStartsAt($now->modify('-1 hour'))->setEndsAt($now->modify('+1 hour'))->setStatus('live');
        $appearance = new SurpriseAppearance($campaign, $this->fixture['reseller'], '2026-11-08', 0,
            $now->modify('-1 minute'), $now->modify('+9 minutes'), $now->modify('+4 minutes'), $now);
        $fixtureManager->persist($campaign);
        $fixtureManager->persist($appearance);
        $campaign->getResellers()->add($this->fixture['reseller']);
        $fixtureManager->flush();
        SurpriseGiftEnvironment::service($fixtureManager, $clock)->claim($this->fixture['reseller'], $appearance->getId());
        foreach (['draft', 'paused', 'ended', 'exhausted', 'live'] as $status) {
            $otherCampaign = (new SurpriseCampaign())->setName('Autre campagne '.$status)->setStatus($status)
                ->setSimType($this->fixture['types'][1])->setAudience('selected')
                ->setStartsAt($now->modify('+1 day'))->setEndsAt($now->modify('+2 days'));
            $otherCampaign->getResellers()->add($this->fixture['reseller']);
            $fixtureManager->persist($otherCampaign);
        }
        // An appearance without a win must be removed as well.
        $fixtureManager->persist(new SurpriseAppearance($otherCampaign, $this->fixture['reseller'], '2026-11-09', 0,
            $now->modify('+1 day'), $now->modify('+1 day +10 minutes'), $now->modify('+1 day +5 minutes'), $now));
        $fixtureManager->flush();
        $connection->insert('surprise_activity_daily', [
            'reseller_id' => $this->fixture['reseller']->getId(), 'day' => '2026-11-08',
            'logins' => 3, 'dashboard_visits' => 7, 'last_seen_at' => '2026-11-08 12:00:00',
        ]);

        $availability = new SimOrderAvailability();
        $orders = new ResellerOrderService($fixtureManager, new ResellerOrderCart(), $availability,
            new SimUsageUpdater($fixtureManager, $availability), new OrderNumberingService($connection));
        $order = $orders->create($this->fixture['reseller'], ['quantities' => [$this->fixture['types'][0]->getId() => 1, $this->fixture['types'][1]->getId() => 1]]);
        $card = $fixtureManager->createQuery('SELECT c FROM App\Entity\CarteSim c ORDER BY c.id')->setMaxResults(1)->getSingleResult();
        $line = (new LignesCommande())->setCommande($order)->setCartesSims($card)->setPrixUnitaire('2.47')
            ->setCreatedAt($now)->setTypeSim($this->fixture['types'][0])->setSerialNumber($card->getSerialNumber())->setNumeroCommande($order->getNumero());
        $pending = (new PendingSimCards())->setSerialNumber('8999999999999999999')->setType($this->fixture['types'][0])
            ->setChapelet($card->getChapelet())->setMigrated(false)->setImportedCsv(false);
        $fixtureManager->persist($line);
        $fixtureManager->persist($pending);
        $this->fixture['quota']->setDiscountPercentage('20.00');
        $fixtureManager->persist((new Quota())->setNom('Premium conservé')->setCode('PREMIUM')->setDiscountPercentage('30.00'));
        $reseller = $this->fixture['reseller'];
        $reseller->setSim5Bonus(2)->setSim10Bonus(3)->setSim15Bonus(4)->setSim20Bonus(5);
        $reseller->usageFor($this->fixture['types'][1], true)->redeem(50, 50000);
        $fixtureManager->persist((new Usage())->setUser($reseller)->setType($this->fixture['types'][0])->setConsomation(6));
        foreach ([false, true] as $used) {
            $fixtureManager->persist((new Bonus())->setUser($reseller)->setValeur('10')->setMotif('Bonus à supprimer')->setUsed($used));
        }
        $this->visualDirectory = sys_get_temp_dir().'/sb-reset-visuals-'.bin2hex(random_bytes(8));
        mkdir($this->visualDirectory);
        $this->visualFilename = 'sim-'.bin2hex(random_bytes(16)).'.png';
        file_put_contents($this->visualDirectory.'/'.$this->visualFilename, 'isolated reset visual');
        $fixtureManager->persist((new SimType())->setNom('Type réservé aux cadeaux')->setPrix('0')->setGiftOnly(true)->setImageFilename($this->visualFilename));
        $fixtureManager->flush();
        static::getContainer()->set(SimTypeVisuals::class, new SimTypeVisuals($this->visualDirectory, new SimOrderAvailability(), new \Psr\Log\NullLogger()));
        self::assertSame(2, $fixtureManager->getRepository(CommandeItem::class)->count([]));
        $this->browser->loginUser($this->fixture['admin']);
        // Establish normal account activity before taking strict rollback snapshots.
        $this->browser->request('GET', '/syma/business/config/');
        self::assertResponseIsSuccessful();
    }

    protected function tearDown(): void
    {
        if (isset($this->visualDirectory)) {
            $path = $this->visualDirectory.'/'.$this->visualFilename;
            if (is_file($path)) unlink($path);
            rmdir($this->visualDirectory);
        }
        parent::tearDown();
    }

    private function counts(): array
    {
        $counts = [];
        foreach (['surprise_win', 'surprise_appearance', 'surprise_activity_daily', 'surprise_campaign_reseller', 'surprise_campaign',
            'ligne_facture', 'facture', 'commande_item', 'lignes_commande', 'commande', 'carte_sim', 'pending_sim_cards', 'chapelet',
            'bonus', 'usage', 'user_sim_usage', 'limitation', 'sim_type_quota', 'sim_type'] as $table) {
            $connection = $this->manager->getConnection();
            $counts[$table] = (int) $connection->fetchOne('SELECT COUNT(*) FROM '.$connection->quoteIdentifier($table));
        }
        return $counts;
    }

    private function preserved(): array
    {
        $connection = $this->manager->getConnection();
        $snapshot = ['users' => $connection->fetchAllAssociative('SELECT * FROM user ORDER BY id')];
        foreach ($snapshot['users'] as &$user) {
            foreach (self::BALANCE_COLUMNS as $column) unset($user[$column]);
        }
        unset($user);
        foreach (['quota', 'syma_business_config', 'chapelet_code_format', 'order_number_sequence', 'invoice_number_sequence'] as $table) {
            $snapshot[$table] = $connection->fetchAllAssociative('SELECT * FROM '.$table);
        }
        return $snapshot;
    }

    private const BALANCE_COLUMNS = ['total_bonus', 'sim5_usage', 'sim10_usage', 'sim15_usage', 'sim20_usage', 'sim5_bonus', 'sim10_bonus', 'sim15_bonus', 'sim20_bonus'];

    private function mutableData(): array
    {
        $connection = $this->manager->getConnection();
        $snapshot = ['user' => $connection->fetchAllAssociative('SELECT * FROM user ORDER BY id')];
        foreach (array_keys($this->counts()) as $table) {
            $order = $table === 'surprise_campaign_reseller' ? 'surprise_campaign_id, user_id' : 'id';
            $snapshot[$table] = $connection->fetchAllAssociative('SELECT * FROM '.$connection->quoteIdentifier($table).' ORDER BY '.$order);
        }
        return $snapshot;
    }

    private function assertBalancesAreEmpty(): void
    {
        foreach ($this->manager->getConnection()->fetchAllAssociative('SELECT * FROM user') as $user) {
            foreach (self::BALANCE_COLUMNS as $column) {
                self::assertSame($column === 'total_bonus' ? '0.00' : 0, $user[$column], $column.' was not reset');
            }
        }
    }

    private function reset(): array
    {
        $page = $this->browser->request('GET', '/syma/business/config/');
        $displayedSteps = $page->filter('#sb-database-reset [data-database-reset-step-key]')->each(static fn ($node) => $node->attr('data-database-reset-step-key'));
        $form = $page->filter('#sb-database-reset form')->form()->getPhpValues();
        $form['confirmation'] = 'VIDER';
        $this->browser->request('POST', '/reset-database', $form, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $result = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        if ($result['success']) self::assertSame($displayedSteps, array_column($result['steps'], 'key'));
        return $result;
    }

    public function testResetHandlesGiftDocumentsAndGroupedOrdersWithForeignKeysEnabled(): void
    {
        $preserved = $this->preserved();
        self::assertSame(6, $this->counts()['surprise_campaign']);
        self::assertSame(6, $this->counts()['surprise_campaign_reseller']);
        self::assertSame(2, $this->counts()['surprise_appearance']);
        self::assertSame(1, $this->counts()['surprise_activity_daily']);
        $result = $this->reset();
        self::assertResponseIsSuccessful();
        self::assertTrue($result['success']);
        foreach ($this->counts() as $table => $count) self::assertSame(0, $count, $table.' was not cleared');
        self::assertSame($preserved, $this->preserved());
        $steps = array_column($result['steps'], null, 'key');
        self::assertSame(6, $steps['gift_campaigns']['deleted']);
        self::assertSame(6, $steps['gift_audiences']['deleted']);
        self::assertSame(2, $steps['gift_appearances']['deleted']);
        self::assertSame(1, $steps['gift_history']['deleted']);
        self::assertSame(1, $steps['gift_activity']['deleted']);
        self::assertSame(5, $steps['sim_types']['deleted']);
        self::assertSame(2, $steps['bonus_history']['deleted']);
        self::assertGreaterThan(0, $steps['user_balances']['updated']);
        $this->assertBalancesAreEmpty();
        self::assertStringContainsString('Les profils de quota sont conservés', $result['message']);
        self::assertFileDoesNotExist($this->visualDirectory.'/'.$this->visualFilename);
        self::assertSame([], $this->manager->getConnection()->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    private function stripeCheckout(bool $paid): \App\Entity\OrderCheckout
    {
        static::getContainer()->set(\App\Service\StripeCheckoutGateway::class, new \App\Tests\Support\StripeTestGateway($paid));
        $user = $this->manager->find(\App\Entity\User::class, $this->fixture['reseller']->getId());
        $quota = $user->getQuotas();
        $type = (new \App\Entity\SimType())->setNom('Test Stripe')->setPrix('2.00')->setQuotaLimit($quota, 3);
        $this->manager->persist($type);
        $this->manager->flush();
        $input = ['quantities' => [$type->getId() => 1]];
        $cart = new \App\Service\ResellerOrderCart();
        $option = static::getContainer()->get(\App\Service\SimOrderAvailability::class)->option($user, $type);
        $quote = $cart->quote($cart->select($input, [$option]));
        return static::getContainer()->get(\App\Service\OrderCheckoutService::class)->start($user, $input, str_repeat('c', 32), $quote);
    }

    public function testResetPreservesPendingStripePaymentsAndTheirQuotas(): void
    {
        $checkout = $this->stripeCheckout(false);
        $before = $this->mutableData();
        $result = $this->reset();
        self::assertResponseStatusCodeSame(409);
        self::assertFalse($result['success']);
        self::assertSame($before, $this->mutableData());
        self::assertSame('pending', $checkout->getStatus());
    }

    public function testClosedSandboxPaymentsCanBeResetWithForeignKeysEnabled(): void
    {
        $this->stripeCheckout(true);
        $result = $this->reset();
        self::assertTrue($result['success']);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM order_checkout'));
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM order_checkout_item'));
    }

    /** @dataProvider failures */
    public function testAFailureRollsBackCampaignsGiftsAndEveryEarlierDeletion(string $table, string $step, string $label): void
    {
        $connection = $this->manager->getConnection();
        $counts = $this->counts();
        $preserved = $this->preserved();
        $mutable = $this->mutableData();
        $connection->executeStatement("CREATE TRIGGER prevent_reset_test BEFORE DELETE ON ".$table." BEGIN SELECT RAISE(ABORT, 'Simulated reset failure'); END");
        $result = $this->reset();
        self::assertResponseStatusCodeSame(500);
        self::assertFalse($result['success']);
        self::assertSame($step, $result['failedStep']);
        self::assertStringContainsString($label, $result['message']);
        self::assertStringNotContainsString('SQLSTATE', $result['message']);
        self::assertSame($counts, $this->counts());
        self::assertSame($preserved, $this->preserved());
        self::assertSame($mutable, $this->mutableData());
        self::assertFileExists($this->visualDirectory.'/'.$this->visualFilename);
        self::assertSame([], $connection->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    public static function failures(): iterable
    {
        yield 'failure while deleting campaigns' => ['surprise_campaign', 'gift_campaigns', 'Toutes les campagnes de cadeaux'];
        yield 'failure at the last cleanup step' => ['chapelet', 'chapelets', 'Chapelets'];
        yield 'failure at the final catalogue deletion' => ['sim_type', 'sim_types', 'Tous les types de cartes SIM'];
    }

    public function testResetRemovesCampaignsOfEveryStatusAndCanRunAgainOnEmptyTables(): void
    {
        $connection = $this->manager->getConnection();
        self::assertSame(['draft', 'ended', 'exhausted', 'live', 'paused'], $connection->fetchFirstColumn('SELECT DISTINCT status FROM surprise_campaign ORDER BY status'));
        $result = $this->reset();
        self::assertResponseIsSuccessful();
        self::assertTrue($result['success']);
        foreach ($this->counts() as $count) self::assertSame(0, $count);
        $this->assertBalancesAreEmpty();
        $result = $this->reset();
        self::assertResponseIsSuccessful();
        self::assertTrue($result['success']);
        foreach ($result['steps'] as $step) self::assertSame(0, $step['deleted'] ?? $step['updated']);
    }
}
