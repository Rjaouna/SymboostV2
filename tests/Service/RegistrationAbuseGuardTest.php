<?php

namespace App\Tests\Service;

use App\Service\RegistrationAbuseGuard;
use App\Service\RegistrationHumanChallenge;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class RegistrationAbuseGuardTest extends TestCase
{
    public function testItLimitsRegistrationAttemptsFromOneIpAddress(): void
    {
        $guard = new RegistrationAbuseGuard(new ArrayAdapter());
        $request = Request::create('/register', 'POST', server: ['REMOTE_ADDR' => '203.0.113.10']);

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            self::assertTrue($guard->consume($request));
        }

        self::assertFalse($guard->consume($request));
    }

    public function testHumanChallengeCanOnlyBeUsedOnce(): void
    {
        $request = Request::create('/register', 'POST');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $challenge = new RegistrationHumanChallenge();
        $issued = $challenge->issue($request);
        preg_match('/(\d+) ([+−]) (\d+)/u', $issued['question'], $matches);
        $answer = $matches[2] === '+' ? (int) $matches[1] + (int) $matches[3] : (int) $matches[1] - (int) $matches[3];

        self::assertTrue($challenge->validate($request, $answer));
        self::assertFalse($challenge->validate($request, $answer));
    }
}
