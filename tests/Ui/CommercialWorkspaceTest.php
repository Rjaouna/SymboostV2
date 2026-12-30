<?php

namespace App\Tests\Ui;

use App\Entity\CarteSim;
use App\Entity\Commande;
use App\Entity\Commercial;
use App\Entity\Tournee;
use App\Entity\User;
use App\Entity\Zone;
use App\Entity\SimType;
use App\Entity\Usage;
use App\Service\CommercialDeliverySummary;
use App\Service\CommercialWorkspace;
use App\Tests\Support\AsyncUiEnvironment;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Logging\DebugStack;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CommercialWorkspaceTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    private User $commercialUser;
    private User $foreignClient;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(false);
        $applicationManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame('pdo_sqlite', $applicationManager->getConnection()->getParams()['driver']);
        self::assertTrue($applicationManager->getConnection()->getParams()['memory'] ?? false);
        $isolated = SurpriseGiftEnvironment::manager($applicationManager->getConnection());
        $this->manager = new EntityManager($applicationManager->getConnection(), $isolated->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($this->manager);
        $this->manager->getConnection()->executeStatement('CREATE TABLE tournee_client_history (id INTEGER PRIMARY KEY AUTOINCREMENT, tournee_id INTEGER NOT NULL, client_id INTEGER DEFAULT NULL, client_name VARCHAR(170) NOT NULL, company_name VARCHAR(50) DEFAULT NULL, client_code VARCHAR(50) DEFAULT NULL, city VARCHAR(50) DEFAULT NULL, visited BOOLEAN NOT NULL DEFAULT 0, visited_at DATETIME DEFAULT NULL, recorded_at DATETIME NOT NULL, visit_reason VARCHAR(80), visit_comment TEXT, UNIQUE (tournee_id, client_id))');
        $this->fixture = AsyncUiEnvironment::seed($this->manager);
        $this->commercialUser = $this->manager->createQueryBuilder()->select('u')->from(User::class, 'u')->where('u.email = :email')->setParameter('email', 'commercial-ajax@example.test')->getQuery()->getSingleResult();
        $other = (new Commercial())->setNom('Autre commercial')->setEmail('other-commercial@example.test');
        $zone = (new Zone())->setCodeZone('OTHER')->setNom('Zone privée')->setStatut('encours');
        $tour = (new Tournee())->setCommercial($other)->setZone($zone)->setStatus('pending');
        $this->foreignClient = SurpriseGiftEnvironment::reseller($this->manager, 'private@example.test')->setCodeClient('C99999999')->setNomSociete('Boutique privée')->setTournee($tour)->setCodeZone($zone);
        foreach ([$other, $zone, $tour] as $entity) $this->manager->persist($entity);
        $this->manager->flush();
        $this->browser->loginUser($this->commercialUser);
    }

    public function testDashboardUsesBoundedQueriesAndOnlyAssignedData(): void
    {
        $workspace = static::getContainer()->get(CommercialWorkspace::class);
        $logger = new DebugStack();
        $this->manager->getConnection()->getConfiguration()->setSQLLogger($logger);
        $dashboard = $workspace->dashboard($this->commercialUser);
        self::assertSame(1, $dashboard['active']);
        self::assertSame(1, $dashboard['clients']);
        self::assertSame(0, $dashboard['completed']);
        self::assertCount(4, $logger->queries);
        self::assertSame('Zone démonstration', $dashboard['tours'][0]['zone']);
        self::assertSame($this->fixture['reseller']->getId(), $dashboard['next_clients'][0]['id']);
        $this->manager->getConnection()->getConfiguration()->setSQLLogger(null);

        $this->browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.sb-commercial-home .sb-commercial-home-hero');
        self::assertSelectorExists('.sb-commercial-today .sb-commercial-today-heading');
        self::assertSelectorExists('.sb-commercial-today .sb-commercial-today-serve');
        self::assertSelectorTextContains('.sb-commercial-home-progress', 'Boutique AJAX');
        self::assertSelectorTextNotContains('#main-content', 'Boutique privée');
        self::assertSelectorNotExists('[data-controller="reseller-dashboard"]');
    }

    public function testTourAndDeliveryUseTheSharedClientCard(): void
    {
        $tourId = $this->fixture['tour']->getId();
        $clientId = $this->fixture['reseller']->getId();
        $this->browser->request('GET', '/tournee/tournee/'.$tourId);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.commercial-client-card .commercial-client-location');
        self::assertSelectorExists('.commercial-client-card .commercial-client-stats');
        self::assertSelectorTextContains('.commercial-client-card .commercial-client-action', 'Servir ce client');
        $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$clientId.'214');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.commercial-client-card .commercial-client-identity');
        $this->browser->request('GET', '/advinced/api/commandes/'.$clientId.'?deliverySummary=1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('commercial-client-card', json_decode($this->browser->getResponse()->getContent(), true)['summaryHtml']);
    }

    public function testHomeProgressTracksVisitsAndIsScopedToCommercial(): void
    {
        $this->browser->request('GET', '/commercial/home-progress');
        self::assertResponseIsSuccessful();
        $html = json_decode($this->browser->getResponse()->getContent(), true)['html'];
        self::assertStringContainsString('0/1', $html);
        self::assertStringContainsString('Boutique AJAX', $html);
        self::assertStringNotContainsString('Boutique privée', $html);
        self::assertStringContainsString('waze.com/ul?', $html);

        $visits = static::getContainer()->get(\App\Service\CommercialVisitCompletion::class);
        $applicationManager = static::getContainer()->get(EntityManagerInterface::class);
        $visits->finish($applicationManager->find(User::class, $this->fixture['reseller']->getId()),
            $applicationManager->find(Tournee::class, $this->fixture['tour']->getId()));
        $this->browser->request('GET', '/commercial/home-progress');
        self::assertResponseIsSuccessful();
        $html = json_decode($this->browser->getResponse()->getContent(), true)['html'];
        self::assertStringContainsString('1/1', $html);
        self::assertStringContainsString('100 %', $html);
        self::assertStringNotContainsString('Prochain client', $html);

        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->catchExceptions(true);
        $this->browser->request('GET', '/commercial/home-progress');
        self::assertResponseStatusCodeSame(403);
    }

    public function testHomeProgressWithoutToursAndWithYesterdayVisits(): void
    {
        $progress = static::getContainer()->get(\App\Service\CommercialHomeProgress::class);
        $tour = $this->fixture['tour'];
        $client = $this->fixture['reseller'];
        $client->setTournee(null);
        $this->manager->flush();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
        (new \App\Service\TourneeHistoryRecorder($this->manager))->recordVisit($tour, $client,
            $now->modify('-1 day')->setTimezone(new \DateTimeZone(date_default_timezone_get())));
        $data = $progress->forUser($this->commercialUser, $now);
        self::assertSame(0, $data['served']);
        self::assertSame(0, $data['total']);
        self::assertNull($data['next']);
    }

    public function testClientSearchAndPaginationRemainScoped(): void
    {
        for ($i = 1; $i <= 21; ++$i) {
            SurpriseGiftEnvironment::reseller($this->manager, 'assigned'.$i.'@example.test')
                ->setNomSociete('Client '.str_pad((string) $i, 2, '0', STR_PAD_LEFT))->setCodeClient('C200000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT))
                ->setTournee($this->fixture['tour'])->setCodeZone($this->fixture['zone']);
        }
        $this->manager->flush();
        $this->browser->request('GET', '/commercial/clients');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(20, '.sb-commercial-client-card');
        self::assertSelectorExists('turbo-frame#commercial-clients form[method="get"]');
        self::assertSelectorTextContains('#commercial-clients', 'Page 1 sur 2');
        self::assertSelectorTextNotContains('#commercial-clients', 'Boutique privée');
        $this->browser->request('GET', '/commercial/clients?q=C20000021', [], [], ['HTTP_TURBO_FRAME' => 'commercial-clients']);
        self::assertSelectorCount(1, '.sb-commercial-client-card');
        self::assertSelectorTextContains('#commercial-clients', 'Client 21');
        $this->browser->request('GET', '/commercial/clients?page=2');
        self::assertSelectorCount(2, '.sb-commercial-client-card');
    }

    public function testLegacySelectionAndDirectQrLinksRespectAssignment(): void
    {
        $this->browser->request('GET', '/commercial/advinced/select-client');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('select', 'Boutique privée');
        self::assertSelectorTextContains('select', 'Boutique AJAX');
        $id = $this->foreignClient->getId();
        $this->browser->catchExceptions(true);
        foreach (['/management/advinced/list/commande/comptoir/s45'.$id.'214', '/advinced/api/commandes/'.$id, '/advinced/api/commandes/'.$id.'?deliverySummary=1'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testDeliveryWorksWithoutGiftConfigurationAndKeepsInitialSales(): void
    {
        $id = $this->fixture['reseller']->getId();
        $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$id.'214');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller~="delivery-scanner"][data-controller~="field-invoice"][data-delivery-scanner-token-value][data-delivery-scanner-initial-orders-value="[]"]');
        self::assertSelectorExists('a[data-sb-panel][href="/commercial/clients"]');
        self::assertSelectorNotExists('#main-content script');
        $this->browser->request('GET', '/tournee/tournee/'.$this->fixture['tour']->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[data-sb-panel][href="/management/advinced/list/commande/comptoir/s45'.$id.'214"]');
    }

    public function testScanKeepsPricingAndCannotReserveTheSameChapeletTwice(): void
    {
        $id = $this->fixture['reseller']->getId();
        $token = $this->token($id);
        $url = '/advinced/api/comptoir/'.$id;
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token];
        $this->browser->request('POST', $url, [], [], $headers, json_encode(['chapeletCode' => '02GBA000000001']));
        self::assertResponseIsSuccessful();
        $payload = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertCount(5, $payload['lastScan']['cards']);
        $this->browser->request('GET', '/advinced/api/commandes/'.$id);
        self::assertResponseIsSuccessful();
        $sales = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertCount(1, $sales);
        self::assertSame(5, $sales[0]['qte']);
        self::assertEquals(12.35, $sales[0]['total']);
        $this->browser->request('POST', $url, [], [], $headers, json_encode(['chapeletCode' => '02GBA000000001']));
        self::assertResponseStatusCodeSame(400);
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(3, $manager->getRepository(Commande::class)->count([]));
        self::assertSame(5, $manager->getRepository(CarteSim::class)->count(['reserved' => true]));
        $this->browser->request('POST', '/advinced/api/commandes/'.$id.'/valider-livraison', [], [], $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('error', json_decode($this->browser->getResponse()->getContent(), true));
    }

    public function testCsrfAndForeignClientWritesAreRejectedWithoutReservation(): void
    {
        $csrf = $this->createMock(\Symfony\Component\Security\Csrf\CsrfTokenManagerInterface::class);
        $csrf->expects(self::exactly(3))->method('isTokenValid')->willReturnCallback(fn ($token) =>
            $token->getId() === 'commercial_delivery_'.$this->foreignClient->getId() && $token->getValue() === 'valid-in-this-test');
        static::getContainer()->set('security.csrf.token_manager', $csrf);
        $id = $this->fixture['reseller']->getId();
        foreach (['/advinced/api/comptoir/'.$id, '/advinced/api/commandes/'.$id.'/valider-livraison'] as $url) {
            $this->browser->request('POST', $url, [], [], ['HTTP_X_CSRF_TOKEN' => 'invalid', 'HTTP_ACCEPT' => 'application/json'], '{"chapeletCode":"02GBA000000001"}');
            self::assertResponseStatusCodeSame(403);
        }
        // Passing CSRF must still not grant access to another assignment.
        $this->browser->catchExceptions(true);
        $this->browser->request('POST', '/advinced/api/comptoir/'.$this->foreignClient->getId(), [], [], ['HTTP_X_CSRF_TOKEN' => 'valid-in-this-test', 'HTTP_ACCEPT' => 'application/json'], '{"chapeletCode":"02GBA000000001"}');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(CarteSim::class)->count(['reserved' => true]));
    }

    public function testResellerCannotOpenCommercialClientWorkspace(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->catchExceptions(true);
        $this->browser->request('GET', '/commercial/clients');
        self::assertResponseStatusCodeSame(403);
    }

    public function testStandaloneAccessDoesNotRevealForeignSalesOrInferATourFromZone(): void
    {
        $client = $this->fixture['reseller'];
        $client->setDelivered(true)->setTournee(null);
        $this->manager->flush();
        $this->browser->catchExceptions(true);
        $url = '/advinced/api/commandes/'.$client->getId();
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSame([], json_decode($this->browser->getResponse()->getContent(), true));

        $sale = (new Commande())->setNumero('DETACHED-RECEIPT')->setUser($client)->setCodeClient($client->getCodeClient())
            ->setSimType('Carte Sim 5')->setTypeSim($this->fixture['types'][0])->setQte(5)->setQtevalidee(5)
            ->setTotal(12.35)->setMontantHt(12.35)->setStatus('validee')->setCreatedAt(new \DateTimeImmutable())
            ->setCanalVente(Commande::CANAL_TERRAIN)->setSoldBy('Autre commercial');
        $this->manager->persist($sale);
        $this->manager->flush();
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSame([], json_decode($this->browser->getResponse()->getContent(), true));

        $sale->setSoldBy($this->commercialUser->getNomResponsable());
        $this->manager->flush();
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(1, json_decode($this->browser->getResponse()->getContent(), true));

        $this->fixture['tour']->setStatus('closed');
        $this->manager->flush();
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertNull(static::getContainer()->get(CommercialWorkspace::class)->assertClientAccess($client));
        self::assertSame(0, static::getContainer()->get(CommercialDeliverySummary::class)->forClient($client, $this->commercialUser)['gift']['remaining']);
    }

    public function testDeliveryRecapsBatchRemainingQuantitiesWithoutMixingOrdersAndScans(): void
    {
        $gift = (new SimType())->setNom('Cartes offertes')->setCode('carteoffert')->setGiftOnly(true)->setPrix('0')->setQuotaSimOffertes(3);
        $usage = (new Usage())->setUser($this->fixture['reseller'])->setType($gift)->setConsomation(5);
        $this->manager->persist($gift);
        $this->manager->persist($usage);
        $order = $this->manager->createQueryBuilder()->select('o')->from(Commande::class, 'o')->where('o.numero = :number')->setParameter('number', 'AJAX-ORDER-1')->getQuery()->getSingleResult();
        $order->setQtevalidee(2)->setGift(true)->setStatus('en_cours');
        $this->manager->flush();
        $logger = new DebugStack();
        $this->manager->getConnection()->getConfiguration()->setSQLLogger($logger);
        $service = static::getContainer()->get(CommercialDeliverySummary::class);
        $id = $this->fixture['reseller']->getId();
        $rows = $service->forClients([$id, $this->foreignClient->getId()], $this->commercialUser);
        // Seven batch queries include active-tour eligibility, regardless of the client count.
        self::assertCount(7, $logger->queries);
        $this->manager->getConnection()->getConfiguration()->setSQLLogger(null);
        self::assertSame(15, $rows[$id]['gift']['remaining']);
        self::assertSame(8, $rows[$id]['orders']['remaining']);
        self::assertSame(2, $rows[$id]['orders']['count']);
        self::assertSame(0, $rows[$id]['sales']['cards']);
        self::assertSame(0, $rows[$this->foreignClient->getId()]['orders']['remaining']);
        $this->browser->request('GET', '/commercial/clients');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.commercial-client-stats', '3 chapelets');
        self::assertSelectorTextNotContains('#commercial-clients', 'Boutique privée');
        $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$id.'214');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-delivery-gift-remaining="15"]');
        self::assertSelectorExists('[data-delivery-order-remaining="8"]');
        self::assertSelectorTextContains('#delivery-pending-title', 'En préparation');
        self::assertSelectorTextContains('.sb-delivery-pending-list', 'Carte Sim 5');
        $usage->setConsomation(20);
        $this->manager->flush();
        self::assertSame(15, $service->forClient($this->fixture['reseller'], $this->commercialUser)['gift']['remaining']);
    }

    public function testGiftScanRefreshesTheRecapAndKeepsOnlineOrdersSeparate(): void
    {
        $gift = (new SimType())->setNom('Cartes offertes')->setCode('carteoffert')->setGiftOnly(true)->setPrix('0')->setQuotaSimOffertes(3);
        $usage = (new Usage())->setUser($this->fixture['reseller'])->setType($gift)->setConsomation(5);
        $this->manager->persist($gift);
        $this->manager->persist($usage);
        $chapelet = $this->manager->createQueryBuilder()->select('c')->from(\App\Entity\Chapelet::class, 'c')->where('c.codeChapelet = :code')->setParameter('code', '02GBA000000001')->getQuery()->getSingleResult();
        $chapelet->setTypeCartes($gift);
        $cards = $this->manager->createQueryBuilder()->select('c')->from(CarteSim::class, 'c')->where('c.chapelet = :chapelet')->setParameter('chapelet', $chapelet)->getQuery()->getResult();
        foreach ($cards as $card) $card->setType($gift);
        $this->manager->flush();
        $id = $this->fixture['reseller']->getId();
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $this->token($id)];
        $this->browser->request('POST', '/advinced/api/comptoir/'.$id, [], [], $headers, '{"chapeletCode":"02GBA000000001"}');
        self::assertResponseIsSuccessful();
        $this->browser->request('GET', '/advinced/api/commandes/'.$id.'?deliverySummary=1');
        self::assertResponseIsSuccessful();
        $payload = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertCount(1, $payload['sales']);
        self::assertEquals(0, $payload['sales'][0]['total']);
        self::assertStringContainsString('data-delivery-gift-remaining="10"', $payload['summaryHtml']);
        self::assertStringContainsString('data-delivery-order-remaining="10"', $payload['summaryHtml']);
        self::assertStringContainsString('5 <small>SIM</small>', $payload['summaryHtml']);
    }

    public function testStandaloneSearchFindsOwnTourClientAndKeepsOtherToursPrivate(): void
    {
        $client = $this->fixture['reseller'];
        $this->browser->request('GET', '/commercial/clients', ['mode' => 'standalone', 'q' => $client->getCodeClient()]);
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.sb-commercial-client-card');
        self::assertSelectorTextContains('.sb-commercial-client-card', 'En tournée');
        self::assertSelectorTextContains('.sb-commercial-client-card', 'Ouvrir la livraison');

        $this->browser->request('GET', '/commercial/clients', ['mode' => 'standalone', 'q' => $this->foreignClient->getCodeClient()]);
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(0, '.sb-commercial-client-card');
        self::assertSelectorTextContains('#commercial-clients', 'Aucun client');
    }

    public function testStandaloneSelectionIsAvailableWithoutAnActiveTourAndKeepsItsMode(): void
    {
        $this->fixture['reseller']->setTournee(null)->setDelivered(true);
        for ($i = 1; $i <= 21; ++$i) SurpriseGiftEnvironment::reseller($this->manager, 'standalone'.$i.'@example.test')
            ->setNomSociete('Hors tournée '.str_pad((string) $i, 2, '0', STR_PAD_LEFT))->setCodeClient('C300000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        $this->manager->flush();
        $this->browser->request('GET', '/commercial/clients');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(0, '.sb-commercial-client-card');
        self::assertSelectorExists('a[href="/commercial/clients?mode=standalone"]');
        $this->browser->request('GET', '/commercial/clients?mode=standalone');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(0, '.sb-commercial-client-card');
        self::assertSelectorExists('input[name="mode"][value="standalone"]');
        self::assertSelectorTextNotContains('#commercial-clients', 'Boutique privée');
        self::assertSelectorExists('#commercial-navigation a[href*="mode=standalone"]');
        $this->browser->request('GET', '/commercial/clients?mode=standalone&q=C30000021');
        self::assertSelectorCount(1, '.sb-commercial-client-card');
        self::assertSelectorTextContains('#commercial-clients', 'Hors tournée 21');
        self::assertSelectorTextContains('#commercial-clients', 'Hors tournée · tarif normal');
        $this->browser->request('GET', '/commercial/advinced/select-client');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('select', 'Hors tournée 21');
        self::assertSelectorTextNotContains('select', 'Boutique privée');
    }

    private function token(int $id): string
    {
        $crawler = $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$id.'214');
        self::assertResponseIsSuccessful();
        return $crawler->filter('[data-delivery-scanner-token-value]')->attr('data-delivery-scanner-token-value');
    }
}
