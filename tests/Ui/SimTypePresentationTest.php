<?php

namespace App\Tests\Ui;

use App\Entity\{Quota, SimType};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class SimTypePresentationTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private SimType $type;
    private SimType $gift;
    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(false);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $fixtures = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $fixtures = new EntityManager($this->manager->getConnection(), $fixtures->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtures);
        $fixture = AsyncUiEnvironment::seed($fixtures);
        $this->type = $this->manager->find(SimType::class, $fixture['types'][0]->getId())->setPrix('0.00');
        $this->gift = (new SimType())->setNom('Cadeau uniquement')->setPrix('0.00')->setGiftOnly(true);
        $this->manager->persist($this->gift);
        foreach (['Suprême', 'Premium', 'Advanced', 'Starter'] as $index => $name) {
            $quota = (new Quota())->setNom($name)->setDiscountPercentage((string) $index);
            // Simulate existing French storage, which should also render in English.
            if ($name === 'Suprême') (new \ReflectionProperty(Quota::class, 'nom'))->setValue($quota, 'Suprême');
            $this->manager->persist($quota);
            $this->type->setQuotaLimit($quota, (4 - $index) * 10);
        }
        $this->manager->flush();
        $this->browser->loginUser($fixture['admin']);
    }
    public function testCatalogueShowsQuotasAndOnlyGiftTypesHaveTheGiftIcon(): void
    {
        $page = $this->browser->request('GET', '/sim/type');
        self::assertResponseIsSuccessful();
        $headers = $page->filter('table thead th')->each(static fn ($node) => trim($node->text()));
        self::assertContains('Quotas de commande', $headers);
        self::assertContains('Cadeau', $headers);
        self::assertNotContains('Création', $headers);
        self::assertNotContains('Dernière mise à jour', $headers);
        $ordinary = '[data-sim-type-id="'.$this->type->getId().'"]';
        self::assertSelectorCount(0, $ordinary.' .bi-gift-fill');
        self::assertSelectorTextContains($ordinary, '0,00 €');
        self::assertSame(['Starter', 'Advanced', 'Premium', 'Supreme'], array_slice($page->filter($ordinary.' .sb-sim-quota-chip > span')->each(static fn ($node) => $node->text()), 0, 4));
        self::assertSelectorExists('[data-sim-type-id="'.$this->gift->getId().'"] [aria-label="Réservé aux cadeaux"] .bi-gift-fill');
    }
    public function testDetailKeepsDatesAndPresentsTheOrderedQuotaProfiles(): void
    {
        $page = $this->browser->request('GET', '/sim/type/'.$this->type->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.sb-sim-detail-hero .sb-sim-detail-picture img');
        self::assertSelectorCount(3, '.sb-sim-detail-prices > div');
        self::assertSelectorTextContains('.sb-sim-detail-meta', 'Date de création');
        self::assertSelectorTextContains('.sb-sim-detail-meta', 'Dernière mise à jour');
        self::assertSame(['Starter', 'Advanced', 'Premium', 'Supreme'], array_slice($page->filter('.sb-sim-quota-card-name')->each(static fn ($node) => $node->text()), 0, 4));
        $this->browser->request('GET', '/sim/type/'.$this->gift->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.sb-sim-detail-gift-note .bi-gift');
        self::assertSelectorNotExists('.sb-sim-quota-card');
    }
    public function testNewAndEditFormsUseStarterAdvancedPremiumSupremeOrder(): void
    {
        foreach (['/sim/type/new', '/sim/type/'.$this->type->getId().'/edit'] as $url) {
            $page = $this->browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            $labels = $page->filter('label[for^="sim_type_limit_"]')->each(static fn ($node) => trim($node->text()));
            self::assertSame(['Starter', 'Advanced', 'Premium', 'Supreme'], array_slice($labels, 0, 4));
        }
    }
}
