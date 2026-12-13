<?php

namespace App\Tests\Monitoring;

use App\Monitoring\LogSanitizer;
use PHPUnit\Framework\TestCase;

final class LogSanitizerTest extends TestCase
{
    public function testRemovesSecretsAndSensitiveMetadataRecursively(): void
    {
        $sanitizer = new LogSanitizer();
        $safe = $sanitizer->metadata([
            'route' => 'app_dashboard',
            'password' => 'super-secret',
            'nested' => ['apiKey' => 'sk_test_sensitive', 'status' => 500],
        ]);

        self::assertSame(['route' => 'app_dashboard', 'nested' => ['status' => 500]], $safe);
    }

    public function testMasksCommonCredentialsContactDetailsAndLongNumbers(): void
    {
        $sanitizer = new LogSanitizer();
        $safe = $sanitizer->text('admin@example.com +33 6 12 34 56 78 sk_test_51secret 1234567890123456');

        self::assertStringNotContainsString('admin@example.com', $safe);
        self::assertStringNotContainsString('+33 6 12 34 56 78', $safe);
        self::assertStringNotContainsString('sk_test_51secret', $safe);
        self::assertStringNotContainsString('1234567890123456', $safe);
        self::assertStringContainsString('[e-mail masqué]', $safe);
        self::assertStringContainsString('[clé masquée]', $safe);
    }

    public function testPathDropsQueryAndFragmentBeforeLogging(): void
    {
        $sanitizer = new LogSanitizer();

        self::assertSame('/admin/supervision', $sanitizer->path('/admin/supervision?token=private#events'));
    }

    public function testNonFiniteNumbersCannotBreakEventSerialization(): void
    {
        $sanitizer = new LogSanitizer();

        self::assertSame(['notANumber' => null, 'infinity' => null, 'valid' => 1.5], $sanitizer->metadata([
            'notANumber' => NAN,
            'infinity' => INF,
            'valid' => 1.5,
        ]));
    }
}
