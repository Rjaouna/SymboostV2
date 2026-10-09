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
            ->setNumeroDeTelephone('03 20 86 16 64')
            ->setNumeroDeFixe('03 20 86 16 64')
            ->setRaisonSociale('PRO-MOBILE')
            ->setAdresse('30 PLACE DE LA NOUVELLE AVENTURE, 59000 LILLE')
            ->setNumeroDeRegistre('531565596')
            ->setFormeJuridique('Société à responsabilité limitée (SARL)')
            ->setCodeApeNaf('47.42Z')
            ->setCapitalSocial('687687')
            ->setNumeroDeTvaIntracommunautaire('FR19531565596')
            ->setNumeroSiret('53156559600016')
            ->setPrefixeFacture('SB')
            ->setPrefixeAvoir('AV')
            ->setFormatDateFacture('DDMMYYYY')
            ->setLongueurCompteurFacture(3)
            ->setFormatNomFichierFacture('{type}_{reference}_{client}');

        $manager->persist($config);
        $manager->flush();
    }
}
