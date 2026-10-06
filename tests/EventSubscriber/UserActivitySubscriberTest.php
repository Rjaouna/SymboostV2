<?php

namespace App\Tests\EventSubscriber;

use App\Entity\User;
use App\EventSubscriber\UserActivitySubscriber;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class UserActivitySubscriberTest extends TestCase
{
    public function testItRefreshesStaleAuthenticatedUserActivity(): void
    {
        $user = (new User())->setLastActiveAt(new \DateTimeImmutable('-6 minutes'));
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('flush');

        $subscriber = new UserActivitySubscriber($tokenStorage, $entityManager);
        $subscriber->refreshActivity($this->mainRequestEvent());

        self::assertNotNull($user->getLastActiveAt());
        self::assertGreaterThan(new \DateTimeImmutable('-1 minute'), $user->getLastActiveAt());
    }

    public function testItDoesNotWriteForRecentActivity(): void
    {
        $user = (new User())->setLastActiveAt(new \DateTimeImmutable('-2 minutes'));
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('flush');

        (new UserActivitySubscriber($tokenStorage, $entityManager))->refreshActivity($this->mainRequestEvent());
    }

    private function mainRequestEvent(): RequestEvent
    {
        return new RequestEvent(
            $this->createMock(HttpKernelInterface::class),
            Request::create('/'),
            HttpKernelInterface::MAIN_REQUEST,
        );
    }
}
