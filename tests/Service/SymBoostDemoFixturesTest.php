<?php

namespace App\Tests\Service;

use App\DataFixtures\SymBoostDemoFixtures;
use App\Entity\{Banner, Bonus, CarteSim, Chapelet, ClientFinal, Commande, EmailTemplate, Facture, FieldSaleInvoice, InvoiceOrderLink, LigneFacture, Limitation, LignesCommande, OrderCheckout, PendingSimCards, Quota, SimType, SurpriseCampaign, SymaBusinessConfig, Tournee, Usage, User, UserSimUsage, Zone};
use App\Email\EmailCatalog;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Repository\RepositoryFactory;
use Doctrine\Persistence\ObjectManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SymBoostDemoFixturesTest extends TestCase
{
    public function testDemoDataIsBlockedOutsideDevelopment(): void
    {
        $previousServer = $_SERVER['SYMBOOST_DEMO_PASSWORD'] ?? null;
        $_SERVER['SYMBOOST_DEMO_PASSWORD'] = 'DemoTest123';
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('prod');
        try {
            $this->expectException(\LogicException::class);
            (new SymBoostDemoFixtures($this->createMock(UserPasswordHasherInterface::class), $kernel))
                ->load($this->createMock(ObjectManager::class));
        } finally {
            if ($previousServer === null) unset($_SERVER['SYMBOOST_DEMO_PASSWORD']);
            else $_SERVER['SYMBOOST_DEMO_PASSWORD'] = $previousServer;
        }
    }

    public function testDemoDataCanBeLoadedTwiceWithoutDuplicates(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = SurpriseGiftEnvironment::manager($connection);
        $manager->getConfiguration()->setRepositoryFactory(new class implements RepositoryFactory {
            public function getRepository(EntityManagerInterface $entityManager, string $entityName): EntityRepository
            {
                return new EntityRepository($entityManager, $entityManager->getClassMetadata($entityName));
            }
        });
        $manager = new EntityManager($connection, $manager->getConfiguration());
        SurpriseGiftEnvironment::schema($manager);
        $connection->executeStatement('CREATE TABLE tournee_client_history (id INTEGER PRIMARY KEY AUTOINCREMENT, tournee_id INTEGER NOT NULL, client_id INTEGER, client_name VARCHAR(170) NOT NULL, company_name VARCHAR(50), client_code VARCHAR(50), city VARCHAR(50), visited INTEGER NOT NULL, visited_at DATETIME, recorded_at DATETIME NOT NULL, visit_reason VARCHAR(80), visit_comment TEXT, UNIQUE(tournee_id, client_id))');
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturn('test-hash');
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('test');
        $fixture = new SymBoostDemoFixtures($hasher, $kernel);
        $previous = $_SERVER['SYMBOOST_DEMO_PASSWORD'] ?? null;
        $_SERVER['SYMBOOST_DEMO_PASSWORD'] = 'DemoTest123';
        try {
            for ($run = 0; $run < 2; ++$run) {
                $fixture->load($manager);
                $manager->clear();
                foreach ([Quota::class => 4, SimType::class => 5, Zone::class => 3, User::class => 9,
                    Tournee::class => 3, Chapelet::class => 16, CarteSim::class => 75, Commande::class => 8,
                    Facture::class => 4, Bonus::class => 6, SurpriseCampaign::class => 1, LignesCommande::class => 26,
                    InvoiceOrderLink::class => 3, UserSimUsage::class => 4, PendingSimCards::class => 5,
                    Usage::class => 2, Limitation::class => 2, Banner::class => 1, EmailTemplate::class => count(EmailCatalog::all()),
                    SymaBusinessConfig::class => 1, OrderCheckout::class => 2, FieldSaleInvoice::class => 1,
                    ClientFinal::class => 2, LigneFacture::class => 4] as $entity => $count) {
                    self::assertSame($count, $manager->getRepository($entity)->count([]), $entity);
                }
                self::assertSame(6, (int) $connection->fetchOne('SELECT COUNT(*) FROM tournee_client_history'));
                foreach ($manager->getRepository(Commande::class)->findAll() as $order) {
                    $prepared = (int) $order->getQtevalidee();
                    if (!$order->getRequestedItems()->isEmpty()) self::assertSame($prepared, $order->getRequestedItems()->first()->getValidatedQuantity());
                    self::assertCount($prepared, $order->getLignesCommandes());
                }
                foreach ($manager->getRepository(Facture::class)->findAll() as $invoice) {
                    self::assertEqualsWithDelta($invoice->getMontantHT() + $invoice->getMontantTVA(), $invoice->getMontantTTC(), 0.001);
                }
                $finished = $manager->getRepository(Tournee::class)->findBy(['completed' => true]);
                self::assertCount(1, $finished);
                self::assertCount(0, $finished[0]->getClients());
            }
        } finally {
            if ($previous === null) unset($_SERVER['SYMBOOST_DEMO_PASSWORD']);
            else $_SERVER['SYMBOOST_DEMO_PASSWORD'] = $previous;
            $connection->close();
        }
    }
}
