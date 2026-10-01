<?php

namespace App\DataFixtures;

use App\Entity\SimType;
use App\Service\SimTypeCatalog;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class SimTypeFixtures extends Fixture
{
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
        }

        $manager->flush();
    }
}
