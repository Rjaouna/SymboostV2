<?php

namespace App\Tests\Ui;

use App\Entity\{Commande, User, SimType};
use App\Repository\CommandeRepository;
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Logging\DebugStack;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class DeliveryBoardTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(true);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $fixtures = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $fixtures = new EntityManager($this->manager->getConnection(), $fixtures->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtures);
        $this->fixture = AsyncUiEnvironment::seed($fixtures);
        $this->browser->loginUser($this->fixture['admin']);
    }

    private function orderIds(): array { return array_map('intval', $this->manager->getConnection()->fetchFirstColumn('SELECT id FROM commande ORDER BY id')); }

    private function addClient(int $index): Commande
    {
        $client = SurpriseGiftEnvironment::reseller($this->manager, 'delivery-'.$index.'@example.test')->setCodeClient('D'.str_pad((string) $index, 8, '0', STR_PAD_LEFT))->setNomSociete('Autre boutique '.$index);
        $type = $this->manager->find(SimType::class, $this->fixture['types'][0]->getId());
        $order = (new Commande())->setNumero('DELIVERY-'.$index)->setCodeClient($client->getCodeClient())->setUser($client)
            ->setSimType('Carte Sim 5')->setTypeSim($type)->setQte(5)->setQtevalidee(0)->setTotal('12.35')->setMontantHt(10.29)
            ->setStatus('en_cours')->setCanalVente(Commande::CANAL_CLIENT)->setCreatedAt(new \DateTimeImmutable());
        $this->manager->persist($order);
        $this->manager->flush();
        return $order;
    }

    public function testBoardGroupsOpenOrdersAndExposesTheApprovedControls(): void
    {
        $page = $this->browser->request('GET', '/management/admin/users-with-orders');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Commandes à livrer');
        self::assertSelectorCount(1, '.sb-delivery-group[open]');
        self::assertSelectorTextContains('.sb-delivery-group-heading', '2 commandes');
        self::assertSelectorTextContains('.sb-delivery-group-heading', '10 cartes');
        self::assertSelectorCount(2, '[data-delivery-order]');
        self::assertSelectorExists('[data-delivery-select-all]');
        self::assertSelectorExists('#delivery-clients[data-sb-responsive="false"]');
        self::assertSelectorExists('[data-delivery-selection][hidden]');
        $link = $page->filter('a[aria-label="Scanner la commande AJAX-ORDER-2"]')->link()->getUri();
        parse_str(parse_url($link, PHP_URL_QUERY), $query);
        self::assertSame((string) $this->orderIds()[1], $query['orders'][0]);
    }

    public function testTheListUsesTwoQueriesRegardlessOfTheClientCount(): void
    {
        for ($i = 1; $i <= 8; ++$i) $this->addClient($i);
        $logger = new DebugStack();
        $config = $this->manager->getConnection()->getConfiguration();
        $previous = $config->getSQLLogger();
        $config->setSQLLogger($logger);
        try { $groups = static::getContainer()->get(CommandeRepository::class)->findOpenDeliveryGroups(); }
        finally { $config->setSQLLogger($previous); }
        self::assertCount(9, $groups);
        self::assertCount(2, $logger->queries);
        self::assertSame(10, $groups[0]['cards']);
        self::assertTrue($groups[1]['inProgress']);
    }

    public function testScanningASelectedOrderDoesNotPrepareTheOlderOrder(): void
    {
        [$first, $second] = $this->orderIds();
        $page = $this->browser->request('GET', '/management/list/commande/C12345679', ['orders' => [$second]]);
        self::assertResponseIsSuccessful();
        $initial = json_decode($page->filter('[data-legacy-scan-initial-orders-value]')->attr('data-legacy-scan-initial-orders-value'), true);
        self::assertSame([$second], array_column($initial, 'id'));
        $token = $page->filter('[data-legacy-scan-token-value]')->attr('data-legacy-scan-token-value');
        $this->browser->jsonRequest('POST', '/api/biper/C12345679', ['chapeletCode' => '02GBA000000001', 'orderIds' => [$second]], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT qtevalidee FROM commande WHERE id = ?', [$first]));
        self::assertSame(5, (int) $this->manager->getConnection()->fetchOne('SELECT qtevalidee FROM commande WHERE id = ?', [$second]));
        $this->browser->request('GET', '/api/commandes/C12345679', ['orders' => [$second]]);
        self::assertSame([], json_decode($this->browser->getResponse()->getContent(), true));
    }

    public function testAClosedSelectionNeverFallsBackToAnotherOpenOrder(): void
    {
        [, $second] = $this->orderIds();
        $this->manager->getConnection()->executeStatement("UPDATE commande SET status = 'validee' WHERE id = ?", [$second]);
        $page = $this->browser->request('GET', '/management/list/commande/C12345679');
        $token = $page->filter('[data-legacy-scan-token-value]')->attr('data-legacy-scan-token-value');
        $this->browser->jsonRequest('POST', '/api/biper/C12345679', ['chapeletCode' => '02GBA000000001', 'orderIds' => [$second]], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM lignes_commande'));
    }

    public function testAnotherClientsOrderCannotBeOpenedOrScannedInThisSelection(): void
    {
        $foreign = $this->addClient(1)->getId();
        $this->browser->request('GET', '/management/list/commande/C12345679', ['orders' => [$foreign]]);
        self::assertResponseStatusCodeSame(404);
        $page = $this->browser->request('GET', '/management/list/commande/C12345679');
        $token = $page->filter('[data-legacy-scan-token-value]')->attr('data-legacy-scan-token-value');
        $this->browser->jsonRequest('POST', '/api/biper/C12345679', ['chapeletCode' => '02GBA000000001', 'orderIds' => [$foreign]], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM lignes_commande'));
    }

    public function testInvalidSelectionIsRejectedBeforeStockCanBeChanged(): void
    {
        $page = $this->browser->request('GET', '/management/list/commande/C12345679');
        $token = $page->filter('[data-legacy-scan-token-value]')->attr('data-legacy-scan-token-value');
        $this->browser->jsonRequest('POST', '/api/biper/C12345679', ['chapeletCode' => '02GBA000000001', 'orderIds' => 'all'], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM lignes_commande'));
    }

    public function testResellerCannotAccessTheAdminBoard(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->request('GET', '/management/admin/users-with-orders');
        self::assertResponseStatusCodeSame(403);
    }
}
