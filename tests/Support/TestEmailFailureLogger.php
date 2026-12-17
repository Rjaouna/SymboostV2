<?php

namespace App\Tests\Support;

use App\Logging\EmailFailureLogger;
use App\Monitoring\{AppEventLogger, LogSanitizer};
use Doctrine\DBAL\DriverManager;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

final class TestEmailFailureLogger
{
    public static function create(\Psr\Log\LoggerInterface $logger, string $dsn = ''): EmailFailureLogger
    {
        $events = new AppEventLogger(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
            new Security(new \Symfony\Component\DependencyInjection\Container()), new RequestStack(), new LogSanitizer(), new NullLogger(), 'test');
        return new EmailFailureLogger($logger, $events, $dsn);
    }
}
