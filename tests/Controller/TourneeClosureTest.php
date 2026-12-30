<?php

namespace App\Tests\Controller;

use App\Controller\TourneeController;
use App\Entity\Commercial;
use App\Entity\Tournee;
use App\Entity\Zone;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use App\Service\{CommercialVisitCompletion, TourneeLifecycle, TourneeOverview};
use Doctrine\DBAL\DriverManager;

final class TourneeClosureTest extends TestCase
{
    public function testClosurePreservesCompletedTourAndDoesNotReleaseZoneTwice(): void
    {
        $entityManager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($entityManager); $fixture = AsyncUiEnvironment::seed($entityManager);
        $zone = $fixture['zone']; $tour = $fixture['tour'];
        $fixture['reseller']->setTournee(null)->setDelivered(true); $tour->setCompleted(true); $entityManager->flush();
        $history = new \App\Service\TourneeHistoryRecorder($entityManager);
        $visits = new CommercialVisitCompletion($entityManager, $history);
        $security = new \Symfony\Bundle\SecurityBundle\Security(new Container());
        $workspace = new \App\Service\CommercialWorkspace($entityManager, $this->createMock(\App\Repository\UserRepository::class), $security, new \App\Service\CommercialAccess($security));
        $lifecycle = new TourneeLifecycle($entityManager, $visits, new TourneeOverview($entityManager), $history,
            new \App\Service\FieldSaleCancellation($entityManager, $workspace, $visits));

        $request = Request::create('/tournee/tournee/42/delete', 'POST', ['_token' => 'valid']);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = new RequestStack();
        $requestStack->push($request);
        $authorization = $this->createMock(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/tournee/');

        $container = new Container();
        $container->set('security.authorization_checker', $authorization);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('request_stack', $requestStack);
        $container->set('router', $router);
        $controller = new TourneeController();
        $controller->setContainer($container);

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send');

        $managed = \App\Tests\Support\TestManagedMailer::wrap($mailer);
        $response = $controller->delete($tour, $request, $entityManager, $managed, $lifecycle);

        self::assertSame(303, $response->getStatusCode());
        self::assertTrue($tour->isCompleted());
        self::assertSame('closed', $tour->getStatus());
        self::assertNull($zone->getStatut());

        $zone->setStatut('encours');
        $controller->delete($tour, $request, $entityManager, $managed, $lifecycle);
        self::assertSame('encours', $zone->getStatut());
        self::assertSame(1, (int) $entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM tournee'));
    }
}
