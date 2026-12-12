<?php

namespace App\Tests\Ui;

use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DesignSystemTest extends WebTestCase
{
    public function testTheReferencePageUsesProductionComponentsAndIsRestrictedToAdministrators(): void
    {
        $browser = self::createClient();
        $browser->disableReboot();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $db = $manager->getConnection();
        self::assertSame('pdo_sqlite', $db->getParams()['driver']);
        self::assertTrue($db->getParams()['memory'] ?? false);
        $fixtureManager = SurpriseGiftEnvironment::manager($db);
        $fixtureManager = new EntityManager($db, $fixtureManager->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtureManager);
        $fixture = AsyncUiEnvironment::seed($fixtureManager);
        $browser->loginUser($fixture['reseller']);
        $browser->request('GET', '/_ui/design-system');
        self::assertResponseStatusCodeSame(403);
        $browser->loginUser($fixture['admin']);
        $browser->request('GET', '/_ui/design-system');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('body.app-ui');
        self::assertSelectorTextContains('#main-content h1', 'Design System');
        foreach (['.app-kpi', '.app-table', '.app-form-control', '.app-badge', '.app-card', '#sb-confirm-dialog[aria-describedby]'] as $selector) {
            self::assertSelectorExists($selector);
        }
    }

    public function testTheReferencePageHasNoRouteInProduction(): void
    {
        $kernel = new class('prod', false) extends \App\Kernel {
            public function getProjectDir(): string { return dirname(__DIR__, 2); }
            public function getCacheDir(): string { return $this->getProjectDir().'/var/tmp/design-system-prod-test'; }
        };
        try {
            $kernel->boot();
            self::assertNull($kernel->getContainer()->get('router')->getRouteCollection()->get('app_ui_design_system'));
        } finally {
            $kernel->shutdown();
        }
    }
}
