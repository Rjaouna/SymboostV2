<?php

namespace App\Tests\Logging;

use App\Entity\User;
use App\Logging\EmailFailureLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Exception\TransportException;

final class EmailLoggingIntegrationTest extends KernelTestCase
{
    public function testTheConfiguredLoggerWritesTheCauseImmediately(): void
    {
        self::bootKernel();
        $marker = 'email-log-test-'.bin2hex(random_bytes(6));
        $user = (new User())->setEmail('diagnostic@example.test');
        $cause = new TransportException('535 5.7.8 Authentication failed '.$marker);

        static::getContainer()->get(EmailFailureLogger::class)->logFailure(
            'monthly_usage_reset',
            $user,
            'emails/usages/usage_reset.html.twig',
            new \RuntimeException('Notification failed '.$marker, 0, $cause),
        );

        $record = $this->findRecord($marker);
        self::assertSame('email', $record['channel']);
        self::assertSame('ERROR', $record['level_name']);
        self::assertNotEmpty($record['datetime']);
        self::assertSame('diagnostic@example.test', $record['context']['recipient']);
        self::assertSame('monthly_usage_reset', $record['context']['operation']);
        self::assertSame(TransportException::class, $record['context']['exception']['previous']['class']);
        self::assertStringContainsString('535', $record['context']['exception']['previous']['message']);
    }

    public function testWarningsAreWrittenWithoutWaitingForAnError(): void
    {
        self::bootKernel();
        $marker = 'email-warning-test-'.bin2hex(random_bytes(6));

        static::getContainer()->get('monolog.logger.email')->warning($marker);

        $record = $this->findRecord($marker);
        self::assertSame('WARNING', $record['level_name']);
        self::assertSame('email', $record['channel']);
    }

    private function findRecord(string $marker): array
    {
        $path = self::$kernel->getLogDir().'/email_test-'.date('Y-m-d').'.log';
        self::assertFileExists($path);
        foreach (new \SplFileObject($path) as $line) {
            if (is_string($line) && str_contains($line, $marker)) {
                return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            }
        }

        self::fail('The email log record was not written immediately.');
    }
}
