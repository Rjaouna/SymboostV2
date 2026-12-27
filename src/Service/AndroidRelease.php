<?php

namespace App\Service;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class AndroidRelease
{
    public function __construct(
        private readonly string $directory,
        private readonly string $secret,
        private readonly string $publicUrl,
        private readonly UrlGeneratorInterface $urls,
    ) {}

    /** Only filenames derived from a verified digest may be read. */
    public function current(): ?array
    {
        $manifest = $this->directory.'/current.json';
        if (!is_file($manifest)) return null;
        $data = json_decode((string) file_get_contents($manifest), true);
        if (!is_array($data) || !is_string($data['sha256'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $data['sha256'])
            || !is_string($data['version'] ?? null) || !is_string($data['publishedAt'] ?? null)) return null;
        $file = $this->directory.'/'.$data['sha256'].'.apk';
        if (!is_file($file) || !is_readable($file) || filesize($file) < 1) return null;
        return ['file' => $file, 'sha256' => $data['sha256'], 'version' => $data['version'], 'publishedAt' => $data['publishedAt']];
    }

    public function mobileUrl(string $digest, int $now): string
    {
        return $this->mobileUrlForToken($this->mobileToken($digest, $now));
    }

    public function mobileToken(string $digest, int $now): string
    {
        $payload = $digest.'.'.($now + 600);
        return $payload.'.'.hash_hmac('sha256', $payload, $this->secret);
    }

    public function mobileUrlForToken(string $token): string
    {
        $base = rtrim($this->publicUrl, '/');
        $parts = parse_url($base);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['https', 'http'], true) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \RuntimeException('URL publique Android invalide.');
        }
        return $base.$this->urls->generate('android_release_mobile', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    public function validToken(string $token, int $now): ?string
    {
        if (!preg_match('/^([a-f0-9]{64})\.([0-9]{10})\.([a-f0-9]{64})$/D', $token, $m)) return null;
        if ((int) $m[2] <= $now || (int) $m[2] > $now + 600) return null;
        return hash_equals(hash_hmac('sha256', $m[1].'.'.$m[2], $this->secret), $m[3]) ? $m[1] : null;
    }
}
