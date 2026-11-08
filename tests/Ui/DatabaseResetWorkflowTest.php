<?php

namespace App\Tests\Ui;

use App\Entity\{CommandeItem, LignesCommande, PendingSimCards, SurpriseAppearance, SurpriseCampaign};
use App\Service\{OrderNumberingService, ResellerOrderCart, ResellerOrderService, SimOrderAvailability, SimUsageUpdater};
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
    private int $campaignId;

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
        $campaign = (new SurpriseCampaign())->setName('Campagne à conserver')->setSimType($this->fixture['types'][0])
            ->setQuantity(1)->setUnitPriceCents(247)->setAudience('all')->setCompletedStep(4)->setMaxWinners(3)
            ->setStartsAt($now->modify('-1 hour'))->setEndsAt($now->modify('+1 hour'))->setStatus('live');
        $appearance = new SurpriseAppearance($campaign, $this->fixture['reseller'], '2026-11-08', 0,
            $now->modify('-1 minute'), $now->modify('+9 minutes'), $now->modify('+4 minutes'), $now);
        $fixtureManager->persist($campaign);
        $fixtureManager->persist($appearance);
        $fixtureManager->persist((new SurpriseCampaign())->setName('Brouillon à conserver'));
        $fixtureManager->flush();
        SurpriseGiftEnvironment::service($fixtureManager, $clock)->claim($this->fixture['reseller'], $appearance->getId());
        $this->campaignId = $campaign->getId();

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
        $fixtureManager->flush();
        self::assertSame(2, $fixtureManager->getRepository(CommandeItem::class)->count([]));
        $this->browser->loginUser($this->fixture['admin']);
    }

    private function counts(): array
    {
        $counts = [];
        foreach (['surprise_win', 'ligne_facture', 'facture', 'commande_item', 'lignes_commande', 'commande', 'carte_sim', 'pending_sim_cards', 'chapelet'] as $table) {
            $counts[$table] = (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table);
        }
        return $counts;
    }

    private function preserved(): array
    {
        $connection = $this->manager->getConnection();
        $snapshot = ['users' => $connection->fetchAllAssociative('SELECT id, email, password, code_client, quotas_id, total_bonus FROM user ORDER BY id')];
        foreach (['sim_type', 'quota', 'sim_type_quota', 'user_sim_usage', 'syma_business_config', 'order_number_sequence', 'invoice_number_sequence'] as $table) {
            $snapshot[$table] = $connection->fetchAllAssociative('SELECT * FROM '.$table);
        }
        $snapshot['drafts'] = $connection->fetchAllAssociative("SELECT * FROM surprise_campaign WHERE status = 'draft' ORDER BY id");
        return $snapshot;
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
        $campaign = $this->manager->getConnection()->fetchAssociative('SELECT * FROM surprise_campaign WHERE id = ?', [$this->campaignId]);
        $result = $this->reset();
        self::assertResponseIsSuccessful();
        self::assertTrue($result['success']);
        foreach ($this->counts() as $table => $count) self::assertSame(0, $count, $table.' was not cleared');
        self::assertSame($preserved, $this->preserved());
        $after = $this->manager->getConnection()->fetchAssociative('SELECT * FROM surprise_campaign WHERE id = ?', [$this->campaignId]);
        self::assertSame('paused', $after['status']);
        self::assertSame(0, (int) $after['wins_count']);
        self::assertSame((int) $campaign['schedule_version'] + 1, (int) $after['schedule_version']);
        self::assertSame((int) $campaign['revision'] + 1, (int) $after['revision']);
        self::assertSame($campaign['name'], $after['name']);
        self::assertSame($campaign['max_winners'], $after['max_winners']);
        foreach (['status', 'wins_count', 'schedule_version', 'revision', 'updated_at'] as $changedColumn) {
            unset($campaign[$changedColumn], $after[$changedColumn]);
        }
        self::assertSame($campaign, $after);
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM surprise_appearance'));
        self::assertSame([], $this->manager->getConnection()->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    public function testALateFailureRollsBackTheGiftHistoryAndEveryEarlierDeletion(): void
    {
        $connection = $this->manager->getConnection();
        $counts = $this->counts();
        $preserved = $this->preserved();
        $campaign = $connection->fetchAssociative('SELECT * FROM surprise_campaign WHERE id = ?', [$this->campaignId]);
        $connection->executeStatement("CREATE TRIGGER prevent_reset_test BEFORE DELETE ON chapelet BEGIN SELECT RAISE(ABORT, 'Simulated late failure'); END");
        $result = $this->reset();
        self::assertResponseStatusCodeSame(500);
        self::assertFalse($result['success']);
        self::assertSame('chapelets', $result['failedStep']);
        self::assertStringContainsString('Chapelets', $result['message']);
        self::assertStringNotContainsString('SQLSTATE', $result['message']);
        self::assertSame($counts, $this->counts());
        self::assertSame($preserved, $this->preserved());
        self::assertSame($campaign, $connection->fetchAssociative('SELECT * FROM surprise_campaign WHERE id = ?', [$this->campaignId]));
        self::assertSame([], $connection->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    public function testResetDoesNotReactivateAnExhaustedCampaign(): void
    {
        $connection = $this->manager->getConnection();
        $connection->update('surprise_campaign', ['status' => 'exhausted'], ['id' => $this->campaignId]);
        $result = $this->reset();
        self::assertResponseIsSuccessful();
        self::assertTrue($result['success']);
        self::assertSame('exhausted', $connection->fetchOne('SELECT status FROM surprise_campaign WHERE id = ?', [$this->campaignId]));
        self::assertSame(0, (int) $connection->fetchOne('SELECT wins_count FROM surprise_campaign WHERE id = ?', [$this->campaignId]));
    }
}
