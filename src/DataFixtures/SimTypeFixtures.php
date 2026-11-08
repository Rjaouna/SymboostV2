<?php

namespace App\DataFixtures;

use App\Entity\SimType;
use App\Service\SimTypeCatalog;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class SimTypeFixtures extends Fixture implements \Doctrine\Common\DataFixtures\DependentFixtureInterface
{
    public function getDependencies(): array { return [QuotaFixtures::class]; }
    public function load(ObjectManager $manager): void
    {
        foreach (SimTypeCatalog::all() as $code => $simTypeData) {
            $simType = (new SimType())
                ->setNom($simTypeData['nom'])
                ->setCode($code)
                ->setPrix($simTypeData['prix'])
                ->setCreatedAt(new \DateTimeImmutable($simTypeData['createdAt']))
                ->setUpdatedAt(new \DateTimeImmutable($simTypeData['updatedAt']));

            $manager->persist($simType);
            $simType->setGiftOnly($code === 'carteoffert');
            if (!$simType->isGiftOnly()) foreach ($manager->getRepository(\App\Entity\Quota::class)->findAll() as $quota) {
                $volume = ['first' => 20, 'second' => 30, 'third' => 40, 'fourth' => 50][$quota->getCode()] ?? 0;
                $simType->setQuotaLimit($quota, $volume);
            }
        }

        $manager->flush();
    }
}
