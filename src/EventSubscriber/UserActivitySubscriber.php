<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class UserActivitySubscriber implements EventSubscriberInterface
{
    private const REFRESH_INTERVAL = 'PT5M';

    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['refreshActivity', -10]];
    }

    public function refreshActivity(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User) {
            return;
        }

        $now = new \DateTimeImmutable();
        $lastActiveAt = $user->getLastActiveAt();
        if ($lastActiveAt !== null && $lastActiveAt > $now->sub(new \DateInterval(self::REFRESH_INTERVAL))) {
            return;
        }

        $user->setLastActiveAt($now);
        $this->entityManager->flush();
    }
}
