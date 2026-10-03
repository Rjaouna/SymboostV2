<?php

namespace App\Tests\Entity;

use App\Dto\CompanyProfile;
use App\Entity\RegistrationRequest;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class RegistrationRequestTest extends TestCase
{
    public function testTheEmailTokenIsRotatedBeforeTheRegistrationContinues(): void
    {
        $originalHash = hash('sha256', 'email-token');
        $sessionHash = hash('sha256', 'private-session-token');
        $registration = new RegistrationRequest(
            ' CLIENT@EXAMPLE.TEST ',
            $originalHash,
            new \DateTimeImmutable('+24 hours'),
        );

        self::assertSame('client@example.test', $registration->getEmail());
        self::assertTrue($registration->isUsable());

        $registration->verifyEmail($sessionHash);

        self::assertNotNull($registration->getEmailVerifiedAt());
        self::assertSame($sessionHash, $registration->getTokenHash());
        self::assertNotSame($originalHash, $registration->getTokenHash());
        self::assertSame(RegistrationRequest::STATUS_EMAIL_VERIFIED, $registration->getStatus());
    }

    public function testTheRequestMovesFromCompanyVerificationToCompletion(): void
    {
        $registration = new RegistrationRequest(
            'client@example.test',
            hash('sha256', 'token'),
            new \DateTimeImmutable('+24 hours'),
        );
        $company = new CompanyProfile(
            '41816609600069',
            '418166096',
            'OCTO-TECHNOLOGY',
            '34 AVENUE DE L OPERA',
            '75002',
            'PARIS',
            'France',
            'Société par actions simplifiée (SAS)',
            '62.02A',
            'FR16418166096',
            48.8692,
            2.3331,
        );

        $registration->verifyEmail(hash('sha256', 'session-token'));
        $registration->attachCompany($company);

        self::assertSame(RegistrationRequest::STATUS_COMPANY_VERIFIED, $registration->getStatus());
        self::assertSame($company->toArray(), $registration->getCompanyProfile()?->toArray());

        $registration->complete(new User());

        self::assertSame(RegistrationRequest::STATUS_COMPLETED, $registration->getStatus());
        self::assertNotNull($registration->getCompletedAt());
        self::assertFalse($registration->isUsable());
    }

    public function testAnExpiredOrSupersededRequestCannotBeUsed(): void
    {
        $expired = new RegistrationRequest(
            'expired@example.test',
            hash('sha256', 'expired'),
            new \DateTimeImmutable('-1 second'),
        );
        $open = new RegistrationRequest(
            'open@example.test',
            hash('sha256', 'open'),
            new \DateTimeImmutable('+1 hour'),
        );

        self::assertFalse($expired->isUsable());

        $open->supersede();
        self::assertSame(RegistrationRequest::STATUS_SUPERSEDED, $open->getStatus());
        self::assertFalse($open->isUsable());
    }
}
