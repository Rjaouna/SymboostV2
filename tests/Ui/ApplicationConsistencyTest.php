<?php

namespace App\Tests\Ui;

use App\Entity\{CarteSim, Chapelet, Commande, CommandeItem, Facture, LignesCommande, Usage, User};
use App\Repository\CommandeRepository;
use App\Service\InvoiceService;
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class ApplicationConsistencyTest extends WebTestCase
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
        $this->browser->loginUser($this->fixture['admin']);
    }

    public function testQrDownloadNeverChangesTheClientCityAndIsScopedToTheCommercial(): void
    {
        $client = $this->manager->find(User::class, $this->fixture['reseller']->getId())->setVille('Lille');
        $this->manager->flush();
        $id = $client->getId();
        $this->browser->request('GET', '/qrcode/generate-qrcode/'.$id);
        self::assertResponseIsSuccessful();
        $this->manager->clear();
        self::assertSame('Lille', $this->manager->find(User::class, $id)->getVille());
        $other = SurpriseGiftEnvironment::reseller($this->manager, 'unassigned@example.test')->setCodeClient('C55555555');
        $this->manager->flush();
        $commercial = $this->manager->getRepository(User::class)->findOneBy(['email' => 'commercial-ajax@example.test']);
        $this->browser->loginUser($commercial);
        $this->browser->request('GET', '/qrcode/generate-qrcode/'.$other->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testStockCreationAndAutomaticPreparationRequireCsrfAndPost(): void
    {
        $initial = $this->manager->getRepository(Chapelet::class)->count([]);
        $this->browser->jsonRequest('POST', '/api/scan-chapelet', ['codeChapelet' => '02GBA999999999', 'typeCarteId' => $this->fixture['types'][0]->getId()]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($initial, $this->manager->getRepository(Chapelet::class)->count([]));
        $url = '/management/commande/AJAX-ORDER-1/ajouter-lignes';
        $this->browser->request('GET', $url);
        self::assertResponseStatusCodeSame(405);
        $this->browser->request('POST', $url);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->manager->getRepository(CarteSim::class)->count(['reserved' => true]));
    }

    public function testBonusMalformedJsonIsABadRequestInsteadOfServerFailure(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $page = $this->browser->request('GET', '/userbonus/app/user/Bonus');
        $token = $page->filter('[data-bonus-redemption-csrf-token-value]')->attr('data-bonus-redemption-csrf-token-value');
        $this->browser->request('POST', '/management/bonus/management/redeem', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token], '{invalid');
        self::assertResponseStatusCodeSame(400);
    }

    public function testDeletingConsumptionOrPreparedLineNeverDeletesItsAccountOrSim(): void
    {
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $type = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId());
        $usage = (new Usage())->setUser($user)->setType($type)->setConsomation(1);
        $card = $this->manager->getRepository(CarteSim::class)->findOneBy([]);
        $order = $this->manager->getRepository(Commande::class)->findOneBy([]);
        $line = (new LignesCommande())->setCommande($order)->setNumeroCommande($order->getNumero())->setCartesSims($card)->setSerialNumber($card->getSerialNumber())->setPrixUnitaire('2.47')->setTypeSim($type);
        $this->manager->persist($usage);
        $this->manager->persist($line);
        $this->manager->flush();
        $userId = $user->getId(); $cardId = $card->getId();
        $this->manager->remove($usage);
        $this->manager->remove($line);
        $this->manager->flush();
        $this->manager->clear();
        self::assertNotNull($this->manager->find(User::class, $userId));
        self::assertNotNull($this->manager->find(CarteSim::class, $cardId));
    }

    public function testTypeFilterIncludesGroupedOrdersExactlyOnce(): void
    {
        $order = $this->manager->getRepository(Commande::class)->findOneBy(['numero' => 'AJAX-ORDER-1']);
        $type0 = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId());
        $type1 = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][1]->getId());
        $order->addRequestedItem(new CommandeItem($order, $type0, 5, 247));
        $order->addRequestedItem(new CommandeItem($order, $type1, 5, 247));
        $order->setTypeSim(null)->setQte(10);
        $this->manager->flush();
        $repository = static::getContainer()->get(CommandeRepository::class);
        self::assertSame(1, $repository->countForOperations(['simType' => $this->fixture['types'][1]->getId()]));
        self::assertSame(2, $repository->countForOperations(['simType' => $this->fixture['types'][0]->getId()]));
    }

    public function testMonthlyInvoicesUseSavedAmountsAndAreNotDuplicatedOnRetry(): void
    {
        $order = $this->manager->getRepository(Commande::class)->findOneBy(['numero' => 'AJAX-ORDER-1']);
        $order->setStatus('validee')->setQtevalidee(5);
        $order->getTypeSim()->setPrix('999.00');
        $this->manager->flush();
        $service = static::getContainer()->get(InvoiceService::class);
        self::assertSame(1, $service->generateSalesInvoicesForMonth(new \DateTimeImmutable()));
        $invoice = $this->manager->getRepository(Facture::class)->findOneBy(['numeroFacture' => 'FAC-'.date('Y').'-000001']);
        if ($invoice === null) {
            $invoices = $this->manager->getRepository(Facture::class)->findBy([], ['id' => 'DESC']);
            $invoice = $invoices[0];
        }
        self::assertEqualsWithDelta($invoice->getMontantHT(), array_sum($invoice->getLigneFactures()->map(fn ($line) => $line->getMontantTotalHT())->toArray()), 0.001);
        self::assertSame(0, $service->generateSalesInvoicesForMonth(new \DateTimeImmutable()));
        self::assertSame(3, $this->manager->getRepository(Facture::class)->count([]));
    }

    public function testManualStockRequiresMatchingBundleAndNeverExceedsCapacity(): void
    {
        $type = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId());
        $bundle = (new Chapelet())->setCodeChapelet('02GBA900000001')->setTypeCartes($type)->setReserved(false);
        $this->manager->persist($bundle); $this->manager->flush();
        $page = $this->browser->request('GET', '/carte/sim/new');
        $form = $page->filter('#main-content form')->form(['carte_sim[serialNumber]' => '8999999000000000001',
            'carte_sim[type]' => $type->getId(), 'carte_sim[chapelet]' => $bundle->getId()]);
        $this->browser->submit($form);
        self::assertResponseRedirects('/carte/sim', 303);
        self::assertSame(1, $this->manager->getRepository(CarteSim::class)->count(['chapelet' => $bundle->getId()]));
        $full = $this->manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => '02GBA000000001']);
        $page = $this->browser->request('GET', '/carte/sim/new');
        $form = $page->filter('#main-content form')->form(['carte_sim[serialNumber]' => '8999999000000000002',
            'carte_sim[type]' => $type->getId(), 'carte_sim[chapelet]' => $full->getId()]);
        $this->browser->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(5, $this->manager->getRepository(CarteSim::class)->count(['chapelet' => $full->getId()]));
    }

    public function testBonusGrantPreservesCentsAndAcceptsTheWholeValidatedReason(): void
    {
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId())->setTotalBonus('21.13');
        $this->manager->flush();
        $page = $this->browser->request('GET', '/management/bonus/new');
        $form = $page->filter('#main-content form')->form(['bonus[valeur]' => '10', 'bonus[motif]' => str_repeat('A', 200), 'bonus[user]' => $user->getId()]);
        $this->browser->submit($form);
        self::assertResponseRedirects('/management/bonus/', 303);
        $this->manager->clear();
        self::assertSame('31.13', $this->manager->find(User::class, $user->getId())->getTotalBonus());
        self::assertSame(1, $this->manager->getRepository(\App\Entity\Bonus::class)->count([]));
    }

    public function testCounterReservationRollsBackEveryChangeIfRecordingFails(): void
    {
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $bundle = $this->manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => '02GBA000000001']);
        $bundleId = $bundle->getId();
        try {
            static::getContainer()->get(\App\Service\BundleReservation::class)->run($user, $bundle, function (array $cards) use ($bundle): void {
                $bundle->setReserved(true);
                foreach ($cards as $card) $card->setReserved(true);
                $this->manager->flush();
                throw new \RuntimeException('Simulated write failure');
            });
            self::fail('The transaction must fail.');
        } catch (\RuntimeException $error) { self::assertSame('Simulated write failure', $error->getMessage()); }
        $db = $this->manager->getConnection();
        self::assertSame(0, (int) $db->fetchOne('SELECT reserved FROM chapelet WHERE id = ?', [$bundleId]));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM carte_sim WHERE reserved = 1'));
    }

    public function testAutomaticPreparationAlsoReservesCompletelyUsedBundles(): void
    {
        $order = $this->manager->getRepository(Commande::class)->findOneBy(['numero' => 'AJAX-ORDER-1']);
        static::getContainer()->get(\App\Service\OrderPreparationService::class)->complete($order, 'Audit');
        self::assertSame(5, $order->getQtevalidee());
        self::assertSame(1, $this->manager->getRepository(Chapelet::class)->count(['reserved' => true]));
    }

    public function testFlashMessagesEscapeUntrustedHtml(): void
    {
        $html = static::getContainer()->get(\Twig\Environment::class)->render('partials/_flash_messages.html.twig', ['app' => ['flashes' => ['danger' => ['<img src=x onerror=alert(1)>']]]]);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;img', $html);
    }

    public function testInvalidGeolocationDoesNotBecomeZeroZero(): void
    {
        $csrf = $this->createMock(\Symfony\Component\Security\Csrf\CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        static::getContainer()->set('security.csrf.token_manager', $csrf);
        $id = $this->fixture['reseller']->getId();
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->jsonRequest('POST', '/geoloc/save', ['latitude' => 'invalid', 'longitude' => []],
            ['HTTP_X_CSRF_TOKEN' => 'test', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(48.8566, $this->manager->find(User::class, $id)->getLatitude());
    }

    public function testAllConfiguredGiftTypesContributeWithTheirOwnFormats(): void
    {
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $first = (new \App\Entity\SimType())->setNom('Cadeau Syma')->setGiftOnly(true)->setPrix('0')->setQuotaSimOffertes(2);
        $second = (new \App\Entity\SimType())->setNom('Cadeau SFR')->setGiftOnly(true)->setPrix('0')->setQuotaSimOffertes(3)->setCardsPerBundle(10);
        $this->manager->persist($first); $this->manager->persist($second);
        $this->manager->persist((new Usage())->setUser($user)->setType($first)->setConsomation(5));
        $this->manager->flush();
        $summary = static::getContainer()->get(\App\Service\CommercialDeliverySummary::class)->forClient($user, $this->manager->find(User::class, $this->fixture['admin']->getId()));
        self::assertSame(35, $summary['gift']['remaining']);
        self::assertSame(4, $summary['gift']['remainingChapelets']);
        self::assertCount(2, $summary['gift']['items']);
        $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$user->getId().'214');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main-content', '1 chapelet = 10 cartes SIM');
        self::assertSelectorTextContains('#main-content', 'Cadeau Syma');
    }

    public function testStockAvailabilityFilterWorksWithoutAPrefix(): void
    {
        $cards = $this->manager->createQueryBuilder()->select('c')->from(CarteSim::class, 'c')->orderBy('c.id')->setMaxResults(2)->getQuery()->getResult();
        $cards[0]->setReserved(true); $this->manager->flush();
        $page = $this->browser->request('GET', '/carte/sim/type/cartesim05?availability=reserved');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($cards[0]->getSerialNumber(), $page->filter('tbody')->text());
        self::assertStringNotContainsString($cards[1]->getSerialNumber(), $page->filter('tbody')->text());
    }

    /** @dataProvider adminPages */
    public function testAdministrativePagesRenderWithoutSideEffects(string $url): void
    {
        $counts = [$this->manager->getRepository(Commande::class)->count([]), $this->manager->getRepository(Facture::class)->count([]), $this->manager->getRepository(CarteSim::class)->count([])];
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSame($counts, [$this->manager->getRepository(Commande::class)->count([]), $this->manager->getRepository(Facture::class)->count([]), $this->manager->getRepository(CarteSim::class)->count([])]);
    }

    public static function adminPages(): iterable
    {
        foreach (['/', '/app/utilisateurs/revendeurs', '/quota', '/quota/new', '/sim/type', '/sim/type/new',
            '/carte/sim', '/carte/sim/new', '/pending/sim/cards', '/limitation', '/zone/', '/zone/new', '/commande',
            '/management/bonus/', '/management/bonus/new', '/app/factures', '/scan-chapelet', '/management/import/carte-sim',
            '/management/generate-serial-numbers', '/tournee/', '/tournee/new', '/client/profile', '/admin/cadeaux'] as $url) yield $url => [$url];
    }

    public function testResellerCannotAccessAdministrativeDataOrControls(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        foreach (['/api/users', '/app/factures', '/carte/sim', '/scan-chapelet', '/sim/type', '/management/bonus/', '/tournee/new', '/zone/new', '/quota/new'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testCounterAndCommercialSalesHandleCommaDecimalPrices(): void
    {
        $type = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId())->setPrix('2,47');
        $this->manager->getConnection()->executeStatement('DELETE FROM limitation');
        $this->manager->flush();
        $id = $this->fixture['reseller']->getId();
        $page = $this->browser->request('GET', '/management/list/commande/comptoir/'.$id);
        $token = $page->filter('[data-legacy-scan-token-value]')->attr('data-legacy-scan-token-value');
        $this->browser->jsonRequest('POST', '/api/comptoir/'.$id, ['chapeletCode' => '02GBA000000001'], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        $page = $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$id.'214');
        $token = $page->filter('[data-delivery-scanner-token-value]')->attr('data-delivery-scanner-token-value');
        $this->browser->jsonRequest('POST', '/advinced/api/comptoir/'.$id, ['chapeletCode' => '02GBA000000002'], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        $orders = $this->manager->createQueryBuilder()->select('o')->from(Commande::class, 'o')->where('o.status = :status')->setParameter('status', 'validee')->getQuery()->getResult();
        self::assertCount(2, $orders);
        foreach ($orders as $order) self::assertSame('12.35', $order->getTotal());
        foreach ($this->manager->getRepository(LignesCommande::class)->findAll() as $line) self::assertSame('2.47', number_format((float) $line->getPrixUnitaire(), 2, '.', ''));
    }

    public function testSerialGeneratorCreatesAValidBundleInsteadOfOrphanSims(): void
    {
        $type = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId());
        $bundle = (new Chapelet())->setCodeChapelet('02GBA900000002')->setTypeCartes($type)->setReserved(false);
        $this->manager->persist($bundle); $this->manager->flush();
        $page = $this->browser->request('GET', '/management/generate-serial-numbers');
        $form = $page->filter('#main-content form')->form(['serial_number_form[prefix]' => '899999900000000',
            'serial_number_form[start]' => '1', 'serial_number_form[end]' => '5', 'serial_number_form[suffix]' => '001',
            'serial_number_form[simType]' => $type->getId(), 'serial_number_form[chapelet]' => $bundle->getId()]);
        $this->browser->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSame(5, $this->manager->getRepository(CarteSim::class)->count(['chapelet' => $bundle->getId()]));
    }

    /** @dataProvider invalidTiers */
    public function testInvalidPriceTiersAreRejectedWithoutServerFailure(string $limit, string $price): void
    {
        $page = $this->browser->request('GET', '/limitation/new');
        $form = $page->filter('#main-content form')->form(['limitation[typeCarte]' => $this->fixture['types'][0]->getId(),
            'limitation[limite]' => $limit, 'limitation[prix]' => $price]);
        $this->browser->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->manager->getRepository(\App\Entity\Limitation::class)->count([]));
    }

    public static function invalidTiers(): iterable
    {
        yield ['0', '2.47']; yield ['10', '-1']; yield ['', '2.47']; yield ['10', ''];
    }
}
