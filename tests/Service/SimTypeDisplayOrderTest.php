<?php

namespace App\Tests\Service;

use App\Entity\SimType;
use App\Repository\SimTypeRepository;
use App\Service\SimTypeDisplayOrder;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class SimTypeDisplayOrderTest extends TestCase
{
    public function testReorderSubsetPreservesOtherTypesAndRejectsStaleOrder(): void
    {
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($manager);
        $types = [];
        foreach (['A', 'B', 'C'] as $name) {
            $type = (new SimType())->setNom($name)->setCode($name)->setPrix('10');
            $manager->persist($type);
            $types[] = $type;
        }
        $manager->flush();
        [$a, $b, $c] = array_map(static fn (SimType $type): int => $type->getId(), $types);
        $order = new SimTypeDisplayOrder($manager);
        self::assertTrue($order->reorder([$a, $c], [$c, $a]));
        $manager->clear();
        $repository = new SimTypeRepository(SurpriseGiftEnvironment::registry($manager));
        self::assertSame([$c, $b, $a], array_map(static fn (SimType $type): int => $type->getId(), $repository->findInDisplayOrder()));
        self::assertFalse($order->reorder([$a, $c], [$c, $a]));
    }
}
