<?php

namespace App\Tests\Controller;

use App\Controller\SurpriseGiftController;
use App\Entity\User;
use App\Service\SurpriseScheduleService;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class SurpriseGiftControllerTest extends TestCase
{
    private EntityManager $manager;
    private User $user;
    private SurpriseGiftController $controller;

    protected function setUp(): void
    {
        $this->manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($this->manager);
        $clock = new MockClock('2026-10-14 10:00:00 UTC');
        $this->user = SurpriseGiftEnvironment::reseller($this->manager, 'api@example.test');
        $campaign = SurpriseGiftEnvironment::campaign($this->manager, $clock->now());
        $this->manager->flush();
        $slot = (new SurpriseScheduleService())->windows($campaign, $this->user->getId(), $clock->now())[0];
        $clock->modify($slot['start']->modify('+1 minute')->format('Y-m-d H:i:s').' UTC');
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(fn ($token) => $token->getId() === 'surprise_claim' && $token->getValue() === 'valid');
        $storage = new TokenStorage();
        $storage->setToken(new PostAuthenticationToken($this->user, 'main', ['ROLE_USER']));
        $routes = new RouteCollection();
        $routes->add('surprise_gift_claim', new Route('/api/cadeaux/{id}/reclamer'));
        $routes->add('lignes_commande_show', new Route('/commande/{numeroCommande}'));
        $routes->add('facture_client_detail', new Route('/document/{id}'));
        $container = new Container();
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('security.token_storage', $storage);
        $container->set('router', new UrlGenerator($routes, new RequestContext()));
        $this->controller = new SurpriseGiftController(SurpriseGiftEnvironment::service($this->manager, $clock), new NullLogger(), true);
        $this->controller->setContainer($container);
    }

    protected function tearDown(): void { $this->manager->close(); $this->manager->getConnection()->close(); }

    public function testPollingAndClaimReturnOnlyOwnGiftAndExistingDocumentLinks(): void
    {
        $available = $this->controller->available();
        self::assertStringContainsString('no-store', $available->headers->get('Cache-Control'));
        $gift = json_decode($available->getContent(), true)['gift'];
        self::assertSame(1, $gift['chapelets']);
        self::assertSame(5, $gift['quantity']);
        $response = $this->controller->claim(Request::create('/', 'POST', server: ['HTTP_X_CSRF_TOKEN' => 'valid']), $gift['id']);
        self::assertSame(200, $response->getStatusCode());
        $win = json_decode($response->getContent(), true)['win'];
        self::assertStringStartsWith('/commande/CDE_', $win['orderUrl']);
        self::assertStringStartsWith('/document/', $win['invoiceUrl']);
        self::assertNotSame($win['invoiceUrl'], $win['creditUrl']);
        self::assertNull(json_decode($this->controller->available()->getContent(), true)['gift']);
    }

    public function testClaimRejectsMissingCsrfBeforeAnyOrderIsCreated(): void
    {
        $gift = json_decode($this->controller->available()->getContent(), true)['gift'];
        $response = $this->controller->claim(Request::create('/', 'POST'), $gift['id']);
        self::assertSame(403, $response->getStatusCode());
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande'));
    }

    public function testCommercialCannotAccessResellerGiftApi(): void
    {
        $this->user->setType('Commercial');
        $this->expectException(AccessDeniedException::class);
        $this->controller->available();
    }
}
