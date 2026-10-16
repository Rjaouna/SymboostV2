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

final class TourneeClosureTest extends TestCase
{
    public function testClosurePreservesCompletedTourAndDoesNotReleaseZoneTwice(): void
    {
        $zone = (new Zone())->setNom('Secteur Nord')->setStatut('encours');
        $tour = (new Tournee())->setZone($zone)->setCommercial((new Commercial())->setNom('Asma'))->setCompleted(true)->setStatus('pending');
        (new \ReflectionProperty(Tournee::class, 'id'))->setValue($tour, 42);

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

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('remove');
        $entityManager->expects(self::exactly(2))->method('persist');
        $entityManager->expects(self::once())->method('flush');
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send');

        $response = $controller->delete($tour, $request, $entityManager, $mailer);

        self::assertSame(302, $response->getStatusCode());
        self::assertTrue($tour->isCompleted());
        self::assertSame('closed', $tour->getStatus());
        self::assertNull($zone->getStatut());

        $zone->setStatut('encours');
        $controller->delete($tour, $request, $entityManager, $mailer);
        self::assertSame('encours', $zone->getStatut());
    }
}
