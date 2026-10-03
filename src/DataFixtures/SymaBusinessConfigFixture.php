<?php

namespace App\DataFixtures;

use App\Entity\SymaBusinessConfig;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

final class SymaBusinessConfigFixture extends Fixture implements FixtureGroupInterface
{
    public static function getGroups(): array
    {
        return ['bootstrap'];
    }

    public function load(ObjectManager $manager): void
    {
        $existingConfig = $manager->getRepository(SymaBusinessConfig::class)->findOneBy([]);

        if ($existingConfig instanceof SymaBusinessConfig) {
            return;
        }

        $config = (new SymaBusinessConfig())
            ->setNomDuResponsable('Administration PRO-MOBILE')
            ->setEmail('service@sym-boost.com')
            ->setNumeroDeTelephone('0000000000')
            ->setNumeroDeFixe('0000000000')
            ->setRaisonSociale('PRO-MOBILE')
            ->setAdresse('30 PLACE DE LA NOUVELLE AVENTURE 59000 LILLE, 59000 LILLE, France')
            ->setNumeroDeRegistre('531565596')
            ->setFormeJuridique('Société à responsabilité limitée (SARL)')
            ->setCodeApeNaf('47.42Z')
            ->setCapitalSocial('687687')
            ->setNumeroDeTvaIntracommunautaire('FR19531565596')
            ->setNumeroSiret('53156559600016');

        $manager->persist($config);
        $manager->flush();
    }
}
