<?php

namespace App\Tests\EventSubscriber;

use App\Entity\User;
use App\EventSubscriber\SurpriseEngagementSubscriber;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

final class SurpriseEngagementSubscriberTest extends TestCase
{
    public function testDashboardVisitsAreCountedWhileAjaxPollingIsExcluded(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE surprise_activity_daily (id INTEGER PRIMARY KEY AUTOINCREMENT, reseller_id INTEGER NOT NULL, day TEXT NOT NULL, logins INTEGER NOT NULL, dashboard_visits INTEGER NOT NULL, last_seen_at TEXT NOT NULL, UNIQUE(reseller_id, day))');
        $user = (new User())->setType('Revendeur');
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, 5);
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $storage = $this->createMock(TokenStorageInterface::class);
        $storage->method('getToken')->willReturn($token);
        $subscriber = new SurpriseEngagementSubscriber($connection, $storage);
        $kernel = $this->createMock(KernelInterface::class);
        foreach (['app_syma_business', 'surprise_availability', 'api_user_information', 'app_syma_business'] as $route) {
            $request = Request::create('/');
            $request->attributes->set('_route', $route);
            $subscriber->dashboard(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
        }
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM surprise_activity_daily'));
        self::assertSame(2, (int) $connection->fetchOne('SELECT dashboard_visits FROM surprise_activity_daily'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT logins FROM surprise_activity_daily'));
        $connection->close();
    }
}
