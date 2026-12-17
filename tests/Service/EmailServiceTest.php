<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Logging\EmailFailureLogger;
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
        $logger->expects(self::once())->method('error')->with('Email notification failed.', self::callback(static function (array $context): bool {
            return $context['operation'] === 'quota_change'
                && $context['recipient'] === 'revendeur@example.test'
                && $context['template'] === 'email.html.twig'
                && $context['exception']['message'] === 'SMTP indisponible';
        }));

        $user = (new User())->setEmail('revendeur@example.test');
        $service = new EmailService(\App\Tests\Support\TestManagedMailer::wrap($mailer), $twig, \App\Tests\Support\TestEmailFailureLogger::create($logger));

        $service->sendQuotaChangeEmail($user, 'email.html.twig', []);

        self::assertTrue(true);
    }

    public function testTemplateFailuresAreLoggedAndKeepTheirExistingException(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $exception = new \Twig\Error\LoaderError('Template not found');
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willThrowException($exception);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('Email notification failed.', self::callback(static function (array $context): bool {
            return $context['stage'] === 'preparation'
                && $context['exception']['class'] === \Twig\Error\LoaderError::class
                && $context['exception']['message'] === 'Template not found';
        }));
        $service = new EmailService(\App\Tests\Support\TestManagedMailer::wrap($mailer), $twig, \App\Tests\Support\TestEmailFailureLogger::create($logger));

        $this->expectExceptionObject($exception);
        $service->sendQuotaChangeEmail((new User())->setEmail('revendeur@example.test'), 'missing.html.twig', []);
    }

    public function testUnexpectedSendErrorsAreLoggedAndRethrown(): void
    {
        $exception = new \RuntimeException('Template rendering failed inside mailer');
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willThrowException($exception);
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturn('<p>Notification</p>');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $service = new EmailService(\App\Tests\Support\TestManagedMailer::wrap($mailer), $twig, \App\Tests\Support\TestEmailFailureLogger::create($logger));

        $this->expectExceptionObject($exception);
        $service->sendQuotaChangeEmail((new User())->setEmail('revendeur@example.test'), 'email.html.twig', []);
    }
}
