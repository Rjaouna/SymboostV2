<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminUserFixture extends Fixture implements FixtureGroupInterface
{
    private const EMAIL = 'admin@sym-boost.com';

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
    }

    public static function getGroups(): array
    {
        return ['bootstrap'];
    }

    public function load(ObjectManager $manager): void
    {
        $plainPassword = getenv('ADMIN_FIXTURE_PASSWORD');

        if (!is_string($plainPassword) || $plainPassword === '') {
            throw new \LogicException('La variable ADMIN_FIXTURE_PASSWORD est obligatoire pour charger l\'administrateur.');
        }

        $user = $manager->getRepository(User::class)->findOneBy(['email' => self::EMAIL]);

        if (!$user instanceof User) {
            $user = new User();
        }

        $user
            ->setEmail(self::EMAIL)
            ->setNomResponsable('Administrateur SYM Boost')
            ->setTelephoneMobile('0000000000')
            ->setIsCommercial(false)
            ->setType('Administrateur')
            ->setRoles(['ROLE_ADMIN'])
            ->setVerified(true)
            ->setMustChangePassword(false)
            ->setSim5Usage(0)
            ->setSim10Usage(0)
            ->setSim15Usage(0)
            ->setSim20Usage(0);

        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));

        $manager->persist($user);
        $manager->flush();
    }
}
