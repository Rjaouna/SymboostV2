<?php
namespace App\Tests\Ui;

use App\Entity\{CarteSim, Chapelet, Commande, LignesCommande, Tournee, Usage, User, Zone};
use App\Service\{CommercialVisitCompletion, TourneeLifecycle, TourneeOverview};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class TourManagementTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    protected function setUp(): void
    {
        $this->browser = static::createClient(); $this->browser->disableReboot(); $this->browser->catchExceptions(true);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $isolated = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $isolated = new EntityManager($this->manager->getConnection(), $isolated->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($isolated);
        $isolated->getConnection()->executeStatement('CREATE TABLE tournee_client_history (id INTEGER PRIMARY KEY AUTOINCREMENT, tournee_id INTEGER NOT NULL, client_id INTEGER DEFAULT NULL, client_name VARCHAR(170) NOT NULL, company_name VARCHAR(50) DEFAULT NULL, client_code VARCHAR(50) DEFAULT NULL, city VARCHAR(50) DEFAULT NULL, visited BOOLEAN NOT NULL DEFAULT 0, visited_at DATETIME DEFAULT NULL, recorded_at DATETIME NOT NULL, visit_reason VARCHAR(80), visit_comment TEXT, UNIQUE (tournee_id, client_id))');
        $this->fixture = AsyncUiEnvironment::seed($isolated);
        $this->browser->loginUser($this->fixture['admin']);
    }
    private function lifecycle(): TourneeLifecycle { return static::getContainer()->get(TourneeLifecycle::class); }
    private function token(string $name): string
    {
        $request = $this->browser->getRequest(); $stack = static::getContainer()->get('request_stack'); $stack->push($request);
        try { $token = static::getContainer()->get('security.csrf.token_manager')->getToken($name)->getValue(); $request->getSession()->save(); return $token; }
        finally { $stack->pop(); }
    }
    private function tour(): Tournee { return $this->manager->find(Tournee::class, $this->fixture['tour']->getId()); }
    private function reseller(): User { return $this->manager->find(User::class, $this->fixture['reseller']->getId()); }

    public function testTheAdminSeesTheTourMetricsAndZonesOnlyCountResellers(): void
    {
        $this->manager->find(User::class, $this->fixture['admin']->getId())->setCodeZone($this->manager->find(Zone::class, $this->fixture['zone']->getId())); $this->manager->flush();
        $metrics = static::getContainer()->get(TourneeOverview::class)->metrics();
        self::assertSame(1, $metrics['active']); self::assertSame(0, $metrics['awaiting']); self::assertSame(1, $metrics['clients']);
        $zones = static::getContainer()->get(TourneeOverview::class)->zones(); self::assertSame(1, $zones[0]['resellers']);
        $this->browser->request('GET', '/'); self::assertResponseIsSuccessful(); self::assertSelectorExists('#admin-tours-title');
        $this->browser->request('GET', '/zone/'); self::assertResponseIsSuccessful(); self::assertSelectorExists('.sb-sector-card');
        $this->browser->request('GET', '/zone/'.$this->fixture['zone']->getId()); self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sb-territory-resellers', 'Boutique AJAX'); self::assertSelectorTextNotContains('.sb-territory-resellers', 'Admin test');
    }
    public function testGenerationIsBlockedForBothActiveAndAwaitingClosureTours(): void
    {
        foreach ([false, true] as $completed) {
            $this->tour()->setCompleted($completed); $this->manager->flush();
            $this->browser->request('GET', '/tournee/gestion/generer'); self::assertResponseIsSuccessful(); self::assertSelectorTextContains('.alert-warning', 'clôturez toutes les tournées');
            $this->browser->request('POST', '/tournee/gestion/generer', ['_token' => $this->token('tournee_generate'), 'assignments' => [$this->fixture['zone']->getId() => $this->fixture['commercial']->getId()], 'counts' => [$this->fixture['zone']->getId() => 1]]);
            self::assertResponseRedirects('/tournee/gestion/generer', 303);
            self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM tournee'));
        }
    }
    public function testCancellationReleasesVisitsWithoutInventingDeliveriesAndRegenerationIsIdempotent(): void
    {
        $before = $this->reseller()->getLastVisite();
        $result = $this->lifecycle()->close(cancel:true);
        self::assertSame(['closed' => 0, 'cancelled' => 1, 'released' => 1, 'salesCancelled' => 0], $result);
        self::assertNull($this->reseller()->getTournee()); self::assertFalse($this->reseller()->isDelivered()); self::assertSame($before, $this->reseller()->getLastVisite());
        self::assertSame('closed', $this->tour()->getStatus()); self::assertFalse($this->tour()->isCompleted());
        self::assertSame(0, static::getContainer()->get(TourneeOverview::class)->metrics()['active']);
        self::assertSame(['closed' => 0, 'cancelled' => 0, 'released' => 0, 'salesCancelled' => 0], $this->lifecycle()->close(cancel:true));
        $page = $this->browser->request('GET', '/tournee/gestion/generer');
        self::assertResponseIsSuccessful();
        $data = $page->filter('#main-content form')->form()->getPhpValues();
        $this->browser->request('POST', '/tournee/gestion/generer', $data); self::assertResponseRedirects('/tournee/', 303);
        $this->browser->request('POST', '/tournee/gestion/generer', $data); self::assertResponseRedirects('/tournee/gestion/generer', 303);
        self::assertSame(2, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM tournee'));
        self::assertNotSame($this->tour()->getId(), $this->reseller()->getTournee()->getId());
    }
    public function testACompletedTourCanBeClosedFromTheAjaxListAndItsZoneIsReleased(): void
    {
        static::getContainer()->get(CommercialVisitCompletion::class)->finish($this->reseller(), $this->tour());
        $page = $this->browser->request('GET', '/tournee/'); self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-sb-refresh-region="tour-index"]'); self::assertSelectorTextContains('[data-tour-id]', 'À clôturer');
        $this->browser->submit($page->filter('form[action="/tournee/gestion/cloturer"]')->form());
        self::assertResponseRedirects('/tournee/', 303); $this->browser->followRedirect();
        self::assertSelectorNotExists('[data-tour-id]'); self::assertSame('closed', $this->tour()->getStatus()); self::assertNull($this->tour()->getZone()->getStatut());
    }
    public function testCancellationDoesNotOrphanAnUnassignedToursSaleAndRollsBackEveryTour(): void
    {
        $zone = (new Zone())->setNom('Autre zone')->setCodeZone('OTHER')->setStatut('encours'); $this->manager->persist($zone);
        $tour = (new Tournee())->setZone($zone)->setCommercial($this->manager->find(\App\Entity\Commercial::class, $this->fixture['commercial']->getId()))->setStatus('pending'); $this->manager->persist($tour);
        $type = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId());
        $order = (new Commande())->setNumero('TERRAIN-UNBILLED')->setUser($this->reseller())->setCodeClient('C12345679')->setTypeSim($type)->setSimType('Carte Sim 5')->setQte(5)->setQtevalidee(5)->setTotal('12.35')->setMontantHt(10.29)->setStatus('validee')->setCanalVente(Commande::CANAL_TERRAIN)->setFieldTour($tour)->setFactured(false); $this->manager->persist($order); $this->manager->flush();
        try { $this->lifecycle()->close(cancel:true); self::fail('An unassigned tour sale must block the bulk cancellation.'); } catch (\DomainException $error) { self::assertStringContainsString('restent non facturées', $error->getMessage()); }
        self::assertSame(2, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM tournee WHERE status <> 'closed'"));
        self::assertSame($this->fixture['tour']->getId(), (int) $this->manager->getConnection()->fetchOne('SELECT tournee_id FROM user WHERE id = ?', [$this->fixture['reseller']->getId()]));
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM commande WHERE numero = 'TERRAIN-UNBILLED' AND factured = 0"));
    }

    public function testCancellationCancelsRemainingClientSaleAndReturnsItsBundleToStock(): void
    {
        $client = $this->reseller();
        $type = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId());
        $bundle = $this->manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => '02GBA000000001']);
        self::assertNotNull($bundle);
        $cards = $this->manager->getRepository(CarteSim::class)->findBy(['chapelet' => $bundle], ['id' => 'ASC']);
        self::assertCount(5, $cards);
        $number = 'TERRAIN-CANCELLED-BY-ADMIN';
        $sale = (new Commande())->setNumero($number)->setUser($client)->setCodeClient('C12345679')->setTypeSim($type)
            ->setSimType('Carte Sim 5')->setQte(5)->setQtevalidee(5)->setTotal('12.35')->setMontantHt(10.29)
            ->setStatus('validee')->setCanalVente(Commande::CANAL_TERRAIN)->setFieldTour($this->tour())
            ->setFieldSeller($this->manager->getRepository(User::class)->findOneBy(['email' => 'commercial-ajax@example.test']))
            ->setFieldCounterGeneration(1)->setFactured(false);
        $this->manager->persist($sale);
        foreach ($cards as $card) {
            $card->setReserved(true)->setPurchasedBy($client)->setUser($client)->setCanalVente('Vente Terrain')->setSoldBy('Commercial test');
            $this->manager->persist((new LignesCommande())->setCommande($sale)->setCartesSims($card)
                ->setTypeSim($type)->setPrixUnitaire('2.47')->setSerialNumber($card->getSerialNumber())
                ->setNumeroCommande($number)->setCreatedAt(new \DateTimeImmutable()));
        }
        $bundle->setReserved(true)->setSoldBy('Commercial test');
        $usage = (new Usage())->setUser($client)->setType($type)->setConsomation(5)->setCounterGeneration(1);
        $this->manager->persist($usage);
        $this->manager->flush();

        $admin = $this->manager->find(User::class, $this->fixture['admin']->getId());
        $result = $this->lifecycle()->close(cancel: true, actor: $admin);

        self::assertSame(1, $result['cancelled']);
        self::assertSame(1, $result['salesCancelled']);
        self::assertNull($client->getTournee());
        self::assertFalse($client->isDelivered());
        self::assertSame('closed', $this->tour()->getStatus());
        self::assertSame('annulee', $sale->getStatus());
        self::assertSame($admin->getId(), $sale->getFieldCancelledBy()?->getId());
        self::assertNotNull($sale->getFieldCancelledAt());
        self::assertFalse($bundle->isReserved());
        self::assertSame(0, $usage->getConsomation());
        foreach ($cards as $card) {
            self::assertFalse($card->isReserved());
            self::assertNull($card->getUser());
            self::assertNull($card->getPurchasedBy());
        }
        foreach ($this->manager->getRepository(LignesCommande::class)->findBy(['commande' => $sale]) as $line) self::assertNull($line->getCartesSims());
    }
    public function testBulkActionsRequireAnAdminAndCsrfAndNeverUseGetForWrites(): void
    {
        $this->browser->request('POST', '/tournee/gestion/annuler', ['_token'=>'invalid']); self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/tournee/gestion/annuler'); self::assertResponseStatusCodeSame(405);
        $this->browser->loginUser($this->fixture['reseller']);
        foreach (['/tournee/gestion/generer','/tournee/gestion/annuler','/tournee/gestion/cloturer'] as $url) { $this->browser->request('POST', $url, ['_token'=>'invalid']); self::assertResponseStatusCodeSame(403); }
        $this->browser->request('GET', '/zone/'); self::assertResponseStatusCodeSame(403);
        self::assertSame('pending', $this->tour()->getStatus());
    }

    public function testIndividualCancellationRequiresCsrfAndLeavesOtherToursOpen(): void
    {
        $zone = (new Zone())->setNom('Autre zone')->setCodeZone('OTHER')->setStatut('encours');
        $other = (new Tournee())->setZone($zone)->setCommercial($this->manager->find(\App\Entity\Commercial::class, $this->fixture['commercial']->getId()))->setStatus('pending');
        $this->manager->persist($zone); $this->manager->persist($other); $this->manager->flush();
        $id = $this->tour()->getId();
        $page = $this->browser->request('GET', '/tournee/');
        $form = $page->filter('form[action="/tournee/gestion/'.$id.'/annuler"]')->form();
        $this->browser->request('POST', '/tournee/gestion/'.$id.'/annuler', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $this->browser->submit($form);
        self::assertResponseRedirects('/tournee/', 303);
        $other = $this->manager->find(Tournee::class, $other->getId());
        $this->manager->refresh($other);
        self::assertSame('pending', $other->getStatus());
        self::assertSame('closed', $this->tour()->getStatus());
        self::assertNull($this->reseller()->getTournee());
    }
    public function testAChangedGenerationPreviewCannotCreateAPartialCycle(): void
    {
        $this->lifecycle()->close(cancel:true);
        try { $this->lifecycle()->generate([$this->fixture['zone']->getId()=>$this->fixture['commercial']->getId()], [$this->fixture['zone']->getId()=>2]); self::fail('Stale counts must be reviewed.'); }
        catch (\DomainException $error) { self::assertStringContainsString('nombre de revendeurs a changé', $error->getMessage()); }
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM tournee WHERE status <> 'closed'"));
    }

    public function testAnOldCancellationCannotTouchANewCycleAndAnOldGenerationCannotBeReplayed(): void
    {
        $old = static::getContainer()->get(TourneeOverview::class)->metrics()['revision'];
        $this->lifecycle()->close(cancel:true, expectedScope:$old);
        $generation = static::getContainer()->get(TourneeOverview::class)->metrics()['revision'];
        $assignments = [$this->fixture['zone']->getId()=>$this->fixture['commercial']->getId()]; $counts=[$this->fixture['zone']->getId()=>1];
        $this->lifecycle()->generate($assignments, $counts, $generation);
        try { $this->lifecycle()->close(cancel:true, expectedScope:$old); self::fail('A stale cancellation must not touch the new cycle.'); }
        catch (\DomainException $error) { self::assertStringContainsString('ont évolué', $error->getMessage()); }
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM tournee WHERE status <> 'closed'"));
        $this->lifecycle()->close(cancel:true);
        try { $this->lifecycle()->generate($assignments,$counts,$generation); self::fail('An old generation form must not create another cycle.'); }
        catch (\DomainException $error) { self::assertStringContainsString('ont évolué', $error->getMessage()); }
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM tournee WHERE status <> 'closed'"));
    }
}
