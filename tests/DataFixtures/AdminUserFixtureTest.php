<?php

namespace App\Tests\DataFixtures;

use App\DataFixtures\AdminUserFixture;
use App\Entity\User;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminUserFixtureTest extends TestCase
{
    public function testFixtureCreatesAVerifiedAdministrator(): void
    {
        putenv('ADMIN_FIXTURE_PASSWORD=fixture-password');

        $persistedUser = null;

        $repository = $this->createMock(ObjectRepository::class);
        $repository->expects(self::once())->method('findOneBy')->with(['email' => 'admin@sym-boost.com'])->willReturn(null);

        $manager = $this->createMock(ObjectManager::class);
        $manager->method('getRepository')->with(User::class)->willReturn($repository);
        $manager
            ->expects(self::once())
            ->method('persist')
            ->willReturnCallback(static function (object $user) use (&$persistedUser): void {
                $persistedUser = $user;
            });
        $manager->expects(self::once())->method('flush');

        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher
            ->expects(self::once())
            ->method('hashPassword')
            ->with(self::isInstanceOf(User::class), 'fixture-password')
            ->willReturn('hashed-password');

        (new AdminUserFixture($hasher))->load($manager);

        self::assertInstanceOf(User::class, $persistedUser);
        self::assertSame('admin@sym-boost.com', $persistedUser->getEmail());
        self::assertContains('ROLE_ADMIN', $persistedUser->getRoles());
        self::assertSame('Administrateur', $persistedUser->getType());
        self::assertTrue($persistedUser->isVerified());
        self::assertSame('hashed-password', $persistedUser->getPassword());
        putenv('ADMIN_FIXTURE_PASSWORD');
    }
}
