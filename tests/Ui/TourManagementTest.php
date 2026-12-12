<?php
namespace App\Tests\Ui;

use App\Entity\{Commande, Tournee, User, Zone};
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
        SurpriseGiftEnvironment::schema($isolated); $this->fixture = AsyncUiEnvironment::seed($isolated);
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
        self::assertSame(['closed' => 0, 'cancelled' => 1, 'released' => 1], $result);
        self::assertNull($this->reseller()->getTournee()); self::assertFalse($this->reseller()->isDelivered()); self::assertSame($before, $this->reseller()->getLastVisite());
        self::assertSame('closed', $this->tour()->getStatus()); self::assertFalse($this->tour()->isCompleted());
        self::assertSame(0, static::getContainer()->get(TourneeOverview::class)->metrics()['active']);
        self::assertSame(['closed' => 0, 'cancelled' => 0, 'released' => 0], $this->lifecycle()->close(cancel:true));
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
    public function testCancellationCannotOrphanAnUnbilledSaleAndRollsBackEveryTour(): void
    {
        $zone = (new Zone())->setNom('Autre zone')->setCodeZone('OTHER')->setStatut('encours'); $this->manager->persist($zone);
        $tour = (new Tournee())->setZone($zone)->setCommercial($this->manager->find(\App\Entity\Commercial::class, $this->fixture['commercial']->getId()))->setStatus('pending'); $this->manager->persist($tour);
        $type = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId());
        $order = (new Commande())->setNumero('TERRAIN-UNBILLED')->setUser($this->reseller())->setCodeClient('C12345679')->setTypeSim($type)->setSimType('Carte Sim 5')->setQte(5)->setQtevalidee(5)->setTotal('12.35')->setMontantHt(10.29)->setStatus('validee')->setCanalVente(Commande::CANAL_TERRAIN)->setFieldTour($tour)->setFactured(false); $this->manager->persist($order); $this->manager->flush();
        try { $this->lifecycle()->close(cancel:true); self::fail('Unbilled sales must be settled.'); } catch (\DomainException $error) { self::assertStringContainsString('restent à facturer', $error->getMessage()); }
        self::assertSame(2, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM tournee WHERE status <> 'closed'"));
        self::assertSame($this->fixture['tour']->getId(), (int) $this->manager->getConnection()->fetchOne('SELECT tournee_id FROM user WHERE id = ?', [$this->fixture['reseller']->getId()]));
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM commande WHERE numero = 'TERRAIN-UNBILLED' AND factured = 0"));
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
