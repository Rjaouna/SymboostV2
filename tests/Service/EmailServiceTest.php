<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\EmailService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Twig\Environment;

final class EmailServiceTest extends TestCase
{
    public function testQuotaNotificationFailureDoesNotBreakTheBusinessOperation(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));

        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturn('<p>Notification</p>');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        $user = (new User())->setEmail('revendeur@example.test');
        $service = new EmailService($mailer, $twig, $logger);

        $service->sendQuotaChangeEmail($user, 'email.html.twig', []);

        self::assertTrue(true);
    }
}
