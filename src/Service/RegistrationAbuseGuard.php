<?php

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Request;

final class RegistrationAbuseGuard
{
    private const MAX_ATTEMPTS_PER_HOUR = 5;
    private const WINDOW_SECONDS = 3600;

    public function __construct(private readonly CacheItemPoolInterface $cache)
    {
    }

    public function consume(Request $request): bool
    {
        $fingerprint = hash('sha256', (string) ($request->getClientIp() ?? 'unknown'));
        $item = $this->cache->getItem('registration_attempts_'.$fingerprint);
        $now = time();
        $attempts = $item->isHit() && is_array($item->get()) ? $item->get() : [];
        $attempts = array_values(array_filter(
            $attempts,
            static fn (mixed $attempt): bool => is_int($attempt) && $attempt > $now - self::WINDOW_SECONDS,
        ));

        if (count($attempts) >= self::MAX_ATTEMPTS_PER_HOUR) {
            return false;
        }

        $attempts[] = $now;
        $item->set($attempts);
        $item->expiresAfter(self::WINDOW_SECONDS);
        $this->cache->save($item);

        return true;
    }
}
