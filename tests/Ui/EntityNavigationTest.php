<?php

namespace App\Tests\Ui;

use App\Entity\User;
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class EntityNavigationTest extends WebTestCase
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
        $isolated = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $isolated = new EntityManager($this->manager->getConnection(), $isolated->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($isolated);
        $this->fixture = AsyncUiEnvironment::seed($isolated);
        $this->browser->loginUser($this->fixture['admin']);
    }

    public function testProductionTypeOpensItsRealDetailAndStockCountersStayAvailable(): void
    {
        $page = $this->browser->request('GET', '/stock/cartes/sim');
        self::assertResponseIsSuccessful();
        $type = $this->fixture['types'][0];
        $link = $page->filter('.sb-stock-type-identity a.sb-entity-link')->first();
        self::assertSame('/sim/type/'.$type->getId(), $link->attr('href'));
        self::assertSame('Voir le type de carte', $link->attr('title'));
        self::assertTrue($link->getNode(0)->hasAttribute('data-sb-panel'));
        self::assertGreaterThan(0, $page->filter('.sb-stock-type-metrics a')->count());
        self::assertSelectorExists('[data-sb-panel-back][hidden]');
        $inventory = $page->filter('.sb-stock-type-metrics a')->first()->attr('href');
        $this->browser->request('GET', $inventory);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('aria-label="Voir la carte <a', $this->browser->getResponse()->getContent());
        $this->browser->request('GET', $link->attr('href'));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $type->getNom());
    }

    public function testAdminRelatedLinksUseValidDestinations(): void
    {
        foreach (['/commande', '/sim/type', '/quota', '/limitation', '/app/utilisateurs/'.$this->fixture['reseller']->getId()] as $url) {
            $page = $this->browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            foreach ($page->filter('#main-content a.sb-entity-link')->extract(['href', 'title']) as [$href, $hint]) {
                self::assertNotSame('', $hint);
                $this->browser->request('GET', $href);
                self::assertResponseIsSuccessful();
            }
        }
    }

    public function testResellerInvoiceLinksStayOwnedAndAdminOnlyLabelsStayPlain(): void
    {
        $user = $this->fixture['reseller'];
        $this->browser->loginUser($user);
        $this->browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        $extension = static::getContainer()->get(\App\Twig\EntityNavigationExtension::class);
        self::assertNull($extension->destination('sim_type', $this->fixture['types'][0]->getId()));
        self::assertNull($extension->destination('user', $this->fixture['admin']->getId()));
        self::assertNull($extension->destination('invoice', 1, ['ownerId' => $this->fixture['admin']->getId()]));
        $invoice = $this->manager->getRepository(\App\Entity\Facture::class)->findOneBy(['client' => $this->manager->find(User::class, $user->getId())]);
        $destination = $extension->destination('invoice', $invoice->getId(), ['ownerId' => $user->getId()]);
        self::assertSame('/facture/client/'.$invoice->getId(), $destination['url']);
        $this->browser->request('GET', $destination['url']);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a.sb-entity-link[href^="/sim/type/"]');
        $this->browser->request('GET', '/sim/type/'.$this->fixture['types'][0]->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnknownAndMissingIdentitiesNeverProduceInventedLinksAndLabelsAreEscaped(): void
    {
        $this->browser->request('GET', '/');
        $extension = static::getContainer()->get(\App\Twig\EntityNavigationExtension::class);
        foreach ([null, 0, -1, 'not-an-id'] as $id) self::assertNull($extension->destination('sim_type', $id));
        self::assertNull($extension->destination('unknown', 1));
        $html = static::getContainer()->get('twig')->createTemplate("{% from 'components/_entity_links.html.twig' import link %}{{ link('sim_type', 1, label) }}")
            ->render(['label' => '<img src=x onerror=alert(1)>']);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;img', $html);
    }

    public function testCommercialOnlyReceivesItsOwnTourLink(): void
    {
        $commercial = $this->manager->getRepository(User::class)->findOneBy(['email' => 'commercial-ajax@example.test']);
        $this->browser->loginUser($commercial);
        $this->browser->request('GET', '/tournee/');
        self::assertResponseIsSuccessful();
        $extension = static::getContainer()->get(\App\Twig\EntityNavigationExtension::class);
        $tour = $this->fixture['tour'];
        $own = $extension->destination('tour', $tour->getId(), ['ownerEmail' => $commercial->getEmail()]);
        self::assertNotNull($own);
        $this->browser->request('GET', $own['url']);
        self::assertResponseIsSuccessful();
        self::assertNull($extension->destination('tour', $tour->getId(), ['ownerEmail' => 'another@example.test']));
        self::assertNull($extension->destination('tour', $tour->getId()));
        self::assertNull($extension->destination('sim_type', $this->fixture['types'][0]->getId()));
    }
}
