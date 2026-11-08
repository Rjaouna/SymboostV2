<?php

namespace App\Tests\Controller;

use App\Controller\DatabaseResetController;
use App\Service\DatabaseResetPolicy;
use App\Service\SimOrderAvailability;
use App\Service\SimTypeVisuals;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class DatabaseResetControllerTest extends TestCase
{
    private function visuals(): SimTypeVisuals
    {
        return new SimTypeVisuals(sys_get_temp_dir().'/sb-reset-unit-assets', new SimOrderAvailability(), new \Psr\Log\NullLogger());
    }

    public function testResetIsUnavailableInProductionWithoutTheFeatureFlag(): void
    {
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('prod');

        $controller = new DatabaseResetController();
        $controller->setContainer(new Container());

        $response = $controller->resetDatabase(
            Request::create('/reset-database', Request::METHOD_POST),
            $this->createMock(EntityManagerInterface::class),
            $kernel,
            new DatabaseResetPolicy($kernel),
            $this->createMock(LoggerInterface::class),
            $this->visuals(),
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertSame([
            'success' => false,
            'message' => 'Cette opération est désactivée dans cet environnement.',
        ], json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testResetRequiresACsrfTokenBeforeOpeningATransaction(): void
    {
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('dev');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getConnection');

        $csrfManager = $this->createMock(CsrfTokenManagerInterface::class);
        $csrfManager->expects(self::once())->method('isTokenValid')->willReturn(false);

        $container = new Container();
        $container->set('security.csrf.token_manager', $csrfManager);
        $controller = new DatabaseResetController();
        $controller->setContainer($container);

        $response = $controller->resetDatabase(
            Request::create('/reset-database', Request::METHOD_POST, ['_token' => 'invalid']),
            $entityManager,
            $kernel,
            new DatabaseResetPolicy($kernel),
            $this->createMock(LoggerInterface::class),
            $this->visuals(),
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertSame([
            'success' => false,
            'message' => 'La confirmation a expiré. Rechargez la page avant de réessayer.',
        ], json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testResetRequiresTheConfirmationWordOnTheServerBeforeOpeningATransaction(): void
    {
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('dev');
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getConnection');
        $csrfManager = $this->createMock(CsrfTokenManagerInterface::class);
        $csrfManager->method('isTokenValid')->willReturn(true);
        $container = new Container();
        $container->set('security.csrf.token_manager', $csrfManager);
        $controller = new DatabaseResetController();
        $controller->setContainer($container);

        foreach (['', 'RESET', 'VIDE'] as $confirmation) {
            $response = $controller->resetDatabase(
                Request::create('/reset-database', Request::METHOD_POST, ['_token' => 'valid', 'confirmation' => $confirmation]),
                $entityManager, $kernel, new DatabaseResetPolicy($kernel), $this->createMock(LoggerInterface::class), $this->visuals(),
            );
            self::assertSame(422, $response->getStatusCode());
            self::assertStringContainsString('VIDER', json_decode($response->getContent(), true)['message']);
        }
    }
}
