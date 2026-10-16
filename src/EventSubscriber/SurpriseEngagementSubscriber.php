<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class SurpriseEngagementSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Connection $connection, private readonly TokenStorageInterface $tokenStorage) {}

    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class => 'login', KernelEvents::REQUEST => ['dashboard', -15]];
    }

    public function login(LoginSuccessEvent $event): void { $this->record($event->getUser(), 'logins'); }

    public function dashboard(RequestEvent $event): void
    {
        if ($event->isMainRequest() && $event->getRequest()->isMethod('GET') && $event->getRequest()->attributes->get('_route') === 'app_syma_business') {
            $this->record($this->tokenStorage->getToken()?->getUser(), 'dashboard_visits');
        }
    }

    private function record(mixed $user, string $field): void
    {
        if (!$user instanceof User || $user->getId() === null || $user->getType() !== 'Revendeur') { return; }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $day = $now->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d');
        $sql = 'INSERT INTO surprise_activity_daily (reseller_id, day, logins, dashboard_visits, last_seen_at) VALUES (?, ?, ?, ?, ?)';
        if ($this->connection->getDatabasePlatform()->getName() === 'mysql') {
            $sql .= ' ON DUPLICATE KEY UPDATE '.$field.' = '.$field.' + 1, last_seen_at = VALUES(last_seen_at)';
        } else {
            $sql .= ' ON CONFLICT(reseller_id, day) DO UPDATE SET '.$field.' = '.$field.' + 1, last_seen_at = excluded.last_seen_at';
        }
        $this->connection->executeStatement($sql, [$user->getId(), $day, $field === 'logins' ? 1 : 0, $field === 'dashboard_visits' ? 1 : 0, $now->format('Y-m-d H:i:s')]);
    }
}
