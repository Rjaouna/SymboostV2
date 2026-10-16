<?php

namespace App\Tests\Repository;

use App\Entity\Commercial;
use App\Entity\Tournee;
use App\Entity\Zone;
use App\Repository\CommercialRepository;
use App\Repository\TourneeRepository;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;

final class CommercialTourneeMetricsTest extends TestCase
{
    private EntityManager $entityManager;
    private CommercialRepository $commercialRepository;
    private TourneeRepository $tourneeRepository;

    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([dirname(__DIR__, 2).'/src/Entity'], true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->entityManager = new EntityManager($connection, $config);
        (new SchemaTool($this->entityManager))->createSchema(array_map(
            fn (string $class) => $this->entityManager->getClassMetadata($class),
            [Commercial::class, Zone::class, Tournee::class],
        ));

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);
        $this->commercialRepository = new CommercialRepository($registry);
        $this->tourneeRepository = new TourneeRepository($registry);
    }

    protected function tearDown(): void
    {
        $this->entityManager->close();
    }

    public function testMetricsCombineAccountsByNormalizedEmailAndKeepClosedTours(): void
    {
        $commercial = $this->commercial('Asma@Example.test');
        $duplicate = $this->commercial(' asma@example.test ');
        $this->commercial('available@example.test');
        $zone = (new Zone())->setCodeZone('NORD')->setNom('Secteur Nord');
        $this->entityManager->persist($zone);

        $active = $this->tour($commercial, $zone, false, 'pending');
        $this->tour($commercial, $zone, true, 'pending');
        $this->tour($commercial, $zone, true, 'closed');
        $otherActive = $this->tour($duplicate, $zone, false, 'pending');
        $this->entityManager->flush();

        $metrics = $this->commercialRepository->getTourneeMetricsByEmail();

        self::assertSame(2, $metrics['asma@example.test']['completed']);
        self::assertSame(2, $metrics['asma@example.test']['active']);
        self::assertSame(4, $metrics['asma@example.test']['total']);
        self::assertSame([
            ['id' => $otherActive->getId(), 'zone' => 'Secteur Nord'],
            ['id' => $active->getId(), 'zone' => 'Secteur Nord'],
        ], $metrics['asma@example.test']['tours']);
        self::assertSame(['completed' => 0, 'active' => 0, 'total' => 0, 'tours' => []], $metrics['available@example.test']);

        $active->setCompleted(true)->setStatus('closed');
        $this->entityManager->flush();
        $afterClosure = $this->commercialRepository->getTourneeMetricsByEmail()['asma@example.test'];

        self::assertSame(3, $afterClosure['completed']);
        self::assertSame(1, $afterClosure['active']);
        self::assertSame(4, $afterClosure['total']);
    }

    public function testOpenListExcludesArchivesAndRespectsCommercialScope(): void
    {
        $commercial = $this->commercial('asma@example.test');
        $other = $this->commercial('other@example.test');
        $zone = (new Zone())->setCodeZone('NORD')->setNom('Secteur Nord');
        $this->entityManager->persist($zone);
        $active = $this->tour($commercial, $zone, false, 'pending');
        $finished = $this->tour($commercial, $zone, true, 'pending');
        $this->tour($commercial, $zone, true, 'closed');
        $otherActive = $this->tour($other, $zone, false, 'pending');
        $this->entityManager->flush();

        self::assertSame([$otherActive, $finished, $active], $this->tourneeRepository->findOpenTournees());
        self::assertSame([$finished, $active], $this->tourneeRepository->findOpenTournees($commercial));
    }

    private function commercial(string $email): Commercial
    {
        $commercial = (new Commercial())->setNom('Commercial')->setEmail($email);
        $this->entityManager->persist($commercial);

        return $commercial;
    }

    private function tour(Commercial $commercial, Zone $zone, bool $completed, string $status): Tournee
    {
        $tour = (new Tournee())->setCommercial($commercial)->setZone($zone)->setCompleted($completed)->setStatus($status);
        $this->entityManager->persist($tour);

        return $tour;
    }
}
