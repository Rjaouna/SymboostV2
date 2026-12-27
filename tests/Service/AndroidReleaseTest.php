<?php

namespace App\Tests\Service;

use App\Service\AndroidRelease;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class AndroidReleaseTest extends TestCase
{
    public function testMobileTokenExpiresAndRejectsTampering(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn ($route, $parameters) => '/android-release/mobile/'.$parameters['token']);
        $release = new AndroidRelease('/unused', 'test-secret', 'https://example.test', $urls);
        $digest = str_repeat('a', 64);
        $now = 1800000000;
        $url = $release->mobileUrl($digest, $now);
        $token = basename($url);
        self::assertSame($digest, $release->validToken($token, $now));
        self::assertNull($release->validToken($token, $now + 600));
        self::assertNull($release->validToken('b'.substr($token, 1), $now));
        self::assertNull($release->validToken('../current.json', $now));
    }

    public function testUntrustedManifestCannotChooseAnArbitraryFile(): void
    {
        $directory = sys_get_temp_dir().'/symboost-release-test-'.bin2hex(random_bytes(8));
        mkdir($directory);
        try {
            file_put_contents($directory.'/current.json', json_encode(['sha256' => '../secret', 'version' => '1.0.0', 'publishedAt' => '2026-01-01']));
            $release = new AndroidRelease($directory, 'secret', 'https://example.test', $this->createMock(UrlGeneratorInterface::class));
            self::assertNull($release->current());
        } finally {
            unlink($directory.'/current.json');
            rmdir($directory);
        }
    }

    public function testGeneratedMobileLinkCanBeEncodedAsPng(): void
    {
        if (!extension_loaded('gd')) self::markTestSkipped('Extension GD requise.');
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn ($route, $parameters) => '/android-release/mobile/'.$parameters['token']);
        $release = new AndroidRelease('/unused', 'test-secret', 'https://example.test', $urls);
        $url = $release->mobileUrl(str_repeat('a', 64), 1800000000);
        $png = (new \Endroid\QrCode\Writer\PngWriter())->write(new \Endroid\QrCode\QrCode(data: $url, size: 320, margin: 16))->getString();
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
    }
}
