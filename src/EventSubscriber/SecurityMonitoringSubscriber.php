<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use App\Monitoring\AppEventLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final class SecurityMonitoringSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly AppEventLogger $events) {}

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLoginSuccess',
            LoginFailureEvent::class => 'onLoginFailure',
            LogoutEvent::class => 'onLogout',
        ];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        $this->events->record([
            'code' => 'login_success',
            'category' => 'security',
            'severity' => 'INFO',
            'title' => 'Connexion réussie',
            'description' => 'Un utilisateur s’est authentifié.',
            'source' => 'backend',
            'request' => $event->getRequest(),
            'user' => $user instanceof User ? $user : null,
            'metadata' => ['firewall' => $event->getFirewallName()],
        ]);
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $this->events->record([
            'code' => 'login_failure',
            'category' => 'security',
            'severity' => 'WARNING',
            'title' => 'Échec de connexion',
            'description' => 'Une tentative de connexion a échoué.',
            'source' => 'backend',
            'request' => $event->getRequest(),
            'metadata' => ['firewall' => $event->getFirewallName(), 'exceptionClass' => $event->getException()::class],
        ]);
    }

    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        $this->events->record([
            'code' => 'logout',
            'category' => 'security',
            'severity' => 'INFO',
            'title' => 'Déconnexion',
            'description' => 'Une session utilisateur a été fermée.',
            'source' => 'backend',
            'request' => $event->getRequest(),
            'user' => $user instanceof User ? $user : null,
        ]);
    }
}
