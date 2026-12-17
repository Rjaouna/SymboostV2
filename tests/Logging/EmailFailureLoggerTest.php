<?php

namespace App\Tests\Logging;

use App\Entity\User;
use App\Logging\EmailFailureLogger;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;

final class EmailFailureLoggerTest extends TestCase
{
    public function testFailureContainsRecipientTemplateAndTheOriginalCause(): void
    {
        $handler = new TestHandler();
        $logger = \App\Tests\Support\TestEmailFailureLogger::create(new Logger('email', [$handler]));
        $user = (new User())->setEmail('reseller@example.test');
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, 42);
        $cause = new TransportException('535 5.7.8 Authentication failed');
        $error = new \RuntimeException('Notification failed', 0, $cause);

        $logger->logFailure('monthly_usage_reset', $user, 'emails/usages/usage_reset.html.twig', $error);

        $record = $handler->getRecords()[0];
        self::assertTrue($handler->hasErrorRecords());
        self::assertSame('monthly_usage_reset', $record->context['operation']);
        self::assertSame(42, $record->context['user_id']);
        self::assertSame('reseller@example.test', $record->context['recipient']);
        self::assertSame('emails/usages/usage_reset.html.twig', $record->context['template']);
        self::assertSame(\RuntimeException::class, $record->context['exception']['class']);
        self::assertSame(TransportException::class, $record->context['exception']['previous']['class']);
        self::assertSame('535 5.7.8 Authentication failed', $record->context['exception']['previous']['message']);
        self::assertStringContainsString(__FILE__, $record->context['exception']['file']);
    }

    public function testSmtpCredentialsBodiesAndTraceArgumentsAreNotStored(): void
    {
        $handler = new TestHandler();
        $password = 'smtp-secret-for-tests';
        $dsn = 'smtp://service@example.test:'.$password.'@mail.example.test:465';
        $logger = \App\Tests\Support\TestEmailFailureLogger::create(new Logger('email', [$handler]), $dsn);
        $user = (new User())->setEmail('reseller@example.test')->setPassword('private-user-password');
        $error = new TransportException('Cannot connect using '.$dsn.'; password '.$password);
        $error->appendDebug("> AUTH LOGIN\r\n> ".base64_encode($password)."\r\n< 535 Authentication failed\r\n");

        $logger->logFailure('quota_change', $user, 'email.html.twig', $error);

        $json = json_encode($handler->getRecords()[0]->context, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($password, $json);
        self::assertStringNotContainsString(base64_encode($password), $json);
        self::assertStringNotContainsString('private-user-password', $json);
        self::assertStringNotContainsString('AUTH LOGIN', $json);
        self::assertStringNotContainsString('"args"', $json);
        self::assertStringContainsString('[REDACTED]', $json);
        self::assertStringContainsString('reseller@example.test', $json);
    }

    public function testCredentialUrlsAreRedactedEvenWhenDifferentFromTheConfiguredDsn(): void
    {
        $handler = new TestHandler();
        $logger = \App\Tests\Support\TestEmailFailureLogger::create(new Logger('email', [$handler]));
        $error = new \RuntimeException('Unsupported smtp://other@example.test:encoded%21password@mail.example.test:465');

        $logger->logFailure('quota_change', (new User())->setEmail('reseller@example.test'), 'email.html.twig', $error);

        $message = $handler->getRecords()[0]->context['exception']['message'];
        self::assertStringNotContainsString('encoded%21password', $message);
        self::assertStringContainsString('mail.example.test:465', $message);
    }

    public function testEncodedAndDecodedPasswordsAreRedactedInPreviousExceptions(): void
    {
        $handler = new TestHandler();
        $password = 'test!password@with+symbols';
        $encoded = rawurlencode($password);
        $dsn = 'smtps://service%40example.test:'.$encoded.'@mail.example.test:465';
        $logger = \App\Tests\Support\TestEmailFailureLogger::create(new Logger('email', [$handler]), $dsn);
        $cause = new \RuntimeException('Credentials: '.$password.' '.$encoded.' '.base64_encode($password));

        $logger->logFailure('monthly_usage_reset', (new User())->setEmail('reseller@example.test'), 'email.html.twig', new \RuntimeException('Send failed', 0, $cause));

        $json = json_encode($handler->getRecords()[0]->context, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($password, $json);
        self::assertStringNotContainsString($encoded, $json);
        self::assertStringNotContainsString(base64_encode($password), $json);
        self::assertStringContainsString('Send failed', $json);
        self::assertStringContainsString('[REDACTED]', $json);
    }
}
