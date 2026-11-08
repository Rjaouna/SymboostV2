<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class PasswordChangeRequiredSubscriber implements EventSubscriberInterface
{
    /** @var array<string, true> */
    private const ALLOWED_ROUTES = [
        'app_profile' => true,
        'app_profile_change_password' => true,
        'api_reseller_quota' => true,
        'app_logout' => true,
        'app_forgot_password_request' => true,
        'app_check_email' => true,
        'app_reset_password' => true,
    ];

    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['enforcePasswordChange', -10]];
    }

    public function enforcePasswordChange(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();

        if (!$user instanceof User || !$user->mustChangePassword()) {
            return;
        }

        $route = $event->getRequest()->attributes->get('_route');

        if (is_string($route) && (isset(self::ALLOWED_ROUTES[$route]) || str_starts_with($route, '_'))) {
            return;
        }

        $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_profile')));
    }
}
