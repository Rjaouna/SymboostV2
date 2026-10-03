<?php

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\UserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final class UserCheckerTest extends TestCase
{
    public function testPendingResellersCannotAuthenticate(): void
    {
        $user = (new User())
            ->setType('Revendeur')
            ->setVerified(false);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('compte n’est pas actif');

        (new UserChecker())->checkPreAuth($user);
    }

    public function testAnApprovedResellerCanAuthenticate(): void
    {
        $user = (new User())
            ->setType('Revendeur')
            ->setCodeClient('C12345678')
            ->setVerified(true);

        (new UserChecker())->checkPreAuth($user);

        self::addToAssertionCount(1);
    }

    public function testAdministrativeAccountsAreNotSubjectToResellerApproval(): void
    {
        $user = (new User())
            ->setType('Administration')
            ->setVerified(false);

        (new UserChecker())->checkPreAuth($user);

        self::addToAssertionCount(1);
    }
}
