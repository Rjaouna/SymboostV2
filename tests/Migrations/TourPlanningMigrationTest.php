<?php
namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261212120000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class TourPlanningMigrationTest extends TestCase
{
    public function testTheAdditiveMigrationPreservesLegacyAddressesAndPreventsLossOfFreeText(): void
    {
        require_once dirname(__DIR__,2).'/migrations/Version20261212120000.php';
        $db=DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]);
        $before=new Schema(); $table=$before->createTable('shipping_address'); $table->addColumn('id','integer'); $table->addColumn('address_line1','string'); $table->setPrimaryKey(['id']);
        foreach($before->toSql($db->getDatabasePlatform()) as $sql) $db->executeStatement($sql);
        $db->insert('shipping_address',['id'=>1,'address_line1'=>'Adresse existante']);
        $after=clone $before; $migration=new Version20261212120000($db,new NullLogger()); $migration->up($after);
        $diff=$db->createSchemaManager()->createComparator()->compareSchemas($before,$after);
        foreach($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $db->executeStatement($sql);
        self::assertSame(['address_line1'=>'Adresse existante','full_address'=>null],$db->fetchAssociative('SELECT address_line1, full_address FROM shipping_address'));
        self::assertTrue($db->createSchemaManager()->tablesExist(['tour_planning_lock']));
        $db->update('shipping_address',['full_address'=>'Adresse complète'],['id'=>1]);
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class); $migration->down($after);
    }
}
