<?php

namespace App\Tests\EventSubscriber;

use App\Entity\User;
use App\EventSubscriber\UserLogoutSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final class UserLogoutSubscriberTest extends TestCase
{
    public function testItClearsTheLastActivityOnLogout(): void
    {
        $user = (new User())->setLastActiveAt(new \DateTimeImmutable());
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('flush');

        (new UserLogoutSubscriber($entityManager))->clearActivity(new LogoutEvent(Request::create('/logout'), $token));

        self::assertNull($user->getLastActiveAt());
    }
}
