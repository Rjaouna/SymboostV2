<?php

namespace App\Tests\Controller;

use App\Controller\SurpriseCampaignController;
use App\Entity\SurpriseCampaign;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use App\Repository\SimTypeRepository;
use App\Repository\UserRepository;
use App\Service\SurpriseCampaignConfiguration;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RequestContext;

final class SurpriseCampaignControllerTest extends TestCase
{
    public function testFeatureCanStillBeDisabledForMaintenance(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getConnection');
        $entityManager->expects(self::never())->method('flush');
        $configuration = new SurpriseCampaignConfiguration($this->createMock(SimTypeRepository::class), $this->createMock(UserRepository::class));
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $container = new Container();
        $container->set('security.csrf.token_manager', $csrf);
        $controller = new SurpriseCampaignController($entityManager, $configuration, false);
        $controller->setContainer($container);
        $response = $controller->action(Request::create('/admin/cadeaux/1/action/activate', 'POST', ['_token' => 'valid']), new SurpriseCampaign(), 'activate');
        self::assertSame(409, $response->getStatusCode());
        self::assertFalse(json_decode((string) $response->getContent(), true)['success']);
    }

    public function testConfirmedProgrammingCanBeActivated(): void
    {
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($manager);
        $campaign = SurpriseGiftEnvironment::campaign($manager, new \DateTimeImmutable('now'));
        $campaign->setStatus('draft');
        $manager->flush();
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $routes = new RouteCollection();
        $routes->add('surprise_admin_show', new Route('/admin/cadeaux/{id}'));
        $container = new Container();
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', new UrlGenerator($routes, new RequestContext()));
        $controller = new SurpriseCampaignController($manager, new SurpriseCampaignConfiguration($this->createMock(SimTypeRepository::class), $this->createMock(UserRepository::class)), true);
        $controller->setContainer($container);

        $missingConfirmation = $controller->action(Request::create('/', 'POST', ['revision' => $campaign->getRevision()]), $campaign, 'activate');
        self::assertSame(422, $missingConfirmation->getStatusCode());
        self::assertSame('draft', $campaign->getStatus());
        $response = $controller->action(Request::create('/', 'POST', ['confirmed' => '1', 'revision' => $campaign->getRevision()]), $campaign, 'activate');
        self::assertSame(200, $response->getStatusCode());
        self::assertTrue(json_decode($response->getContent(), true)['success']);
        self::assertSame('live', $campaign->getStatus());
        $manager->close();
        $manager->getConnection()->close();
    }
}
