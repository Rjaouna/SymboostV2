<?php

namespace App\Tests\Support;

use App\Entity\SimType;
use App\Entity\SurpriseCampaign;
use App\Entity\User;
use App\Repository\FactureRepository;
use App\Repository\SimTypeRepository;
use App\Repository\SymaBusinessConfigRepository;
use App\Service\InvoiceGenerationReadiness;
use App\Service\InvoiceNumberingService;
use App\Service\InvoiceService;
use App\Service\OrderNumberingService;
use App\Service\SurpriseGiftService;
use App\Service\SurpriseScheduleService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Proxy\ProxyFactory;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\AbstractManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

final class SurpriseGiftEnvironment
{
    public static function manager(Connection $connection): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([dirname(__DIR__, 2).'/src/Entity'], true);
        $config->setNamingStrategy(new UnderscoreNamingStrategy(CASE_LOWER));
        $config->setAutoGenerateProxyClasses(ProxyFactory::AUTOGENERATE_EVAL);
        $connection->setNestTransactionsWithSavepoints(true);
        return new EntityManager($connection, $config);
    }

    public static function schema(EntityManager $manager): void
    {
        (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
        $schema = new Schema();
        $orders = $schema->createTable('order_number_sequence');
        $orders->addColumn('id', 'integer');
        $orders->addColumn('counter_value', 'bigint');
        $orders->setPrimaryKey(['id']);
        $invoices = $schema->createTable('invoice_number_sequence');
        $invoices->addColumn('document_type', 'string', ['length' => 20]);
        $invoices->addColumn('invoice_date', 'string', ['length' => 10]);
        $invoices->addColumn('counter_value', 'integer');
        $invoices->setPrimaryKey(['document_type', 'invoice_date']);
        foreach ($schema->toSql($manager->getConnection()->getDatabasePlatform()) as $sql) $manager->getConnection()->executeStatement($sql);
    }

    public static function service(EntityManager $manager, ClockInterface $clock): SurpriseGiftService
    {
        return new SurpriseGiftService($manager, new SurpriseScheduleService(), new OrderNumberingService($manager->getConnection()), self::invoices($manager), $clock);
    }

    public static function invoices(EntityManager $manager): InvoiceService
    {
        $registry = self::registry($manager);
        return new InvoiceService($manager, new InvoiceGenerationReadiness(new SimTypeRepository($registry)), new FactureRepository($registry), new InvoiceNumberingService($manager->getConnection(), new SymaBusinessConfigRepository($registry)));
    }

    public static function registry(EntityManager $manager): AbstractManagerRegistry
    {
        return new class($manager) extends AbstractManagerRegistry {
            public function __construct(private readonly EntityManager $manager) { parent::__construct('test', ['default' => 'connection'], ['default' => 'manager'], 'default', 'default', 'Doctrine\Persistence\Proxy'); }
            protected function getService(string $name): object { return $name === 'manager' ? $this->manager : $this->manager->getConnection(); }
            protected function resetService(string $name): void {}
            public function getAliasNamespace(string $alias): string { return 'App\Entity'; }
        };
    }

    public static function reseller(EntityManager $manager, string $email): User
    {
        $user = (new User())->setEmail($email)->setPassword('unused-test-hash')->setRoles(['ROLE_USER'])->setType('Revendeur')
            ->setNomResponsable('Test revendeur')->setNomSociete('Test cadeaux')->setTelephoneMobile('0600000000')->setCodeClient('TEST-'.substr(md5($email), 0, 8))->setVerified(true)
            ->setSim5Usage(7)->setSim10Usage(8)->setSim15Usage(9)->setSim20Usage(10)->setTotalBonus('21.13');
        $manager->persist($user);
        return $user;
    }

    public static function campaign(EntityManager $manager, \DateTimeImmutable $date): SurpriseCampaign
    {
        $type = (new SimType())->setNom('Carte Sim 5')->setCode('cartesim05')->setPrix('2.47');
        $manager->persist($type);
        $day = $date->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d');
        $campaign = (new SurpriseCampaign())->setName('TEST - Cadeaux')->setSimType($type)->setQuantity(1)->setUnitPriceCents(247)
            ->setAudience('all')->setCompletedStep(4)->setMaxWinners(3)->setMaxWinsPerReseller(1)->setAppearancesPerDay(1)
            ->setStartsAt((new \DateTimeImmutable($day.' 00:00:00 Europe/Paris'))->setTimezone(new \DateTimeZone('UTC')))
            ->setEndsAt((new \DateTimeImmutable($day.' 00:00:00 Europe/Paris'))->modify('+1 day')->setTimezone(new \DateTimeZone('UTC')))->setStatus('live');
        $manager->persist($campaign);
        return $campaign;
    }
}
