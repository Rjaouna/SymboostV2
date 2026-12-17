<?php

namespace App\Tests\Service;

use App\Entity as E;
use App\Service\{DatabaseResetCatalog, SelectiveDatabaseReset};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class SelectiveDatabaseResetTest extends TestCase
{
    private function fixture(): array
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        $manager = SurpriseGiftEnvironment::manager($connection);
        SurpriseGiftEnvironment::schema($manager);
        $fixture = AsyncUiEnvironment::seed($manager);
        return [$manager, $fixture];
    }

    public function testSelectiveOrdersPreserveAccountsAndConfiguration(): void
    {
        [$manager] = $this->fixture();
        $db = $manager->getConnection();
        $db->beginTransaction();
        try {
            (new SelectiveDatabaseReset())->execute($manager, DatabaseResetCatalog::expand(['orders']));
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM commande'));
        self::assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM user'));
        self::assertGreaterThan(0, (int) $db->fetchOne('SELECT COUNT(*) FROM facture'));
        self::assertSame([], $db->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    public function testPendingAndLivePaymentsAreProtected(): void
    {
        [$manager, $fixture] = $this->fixture();
        $checkout = new E\OrderCheckout($fixture['reseller'], str_repeat('a', 32), [], true);
        $manager->persist($checkout);
        $manager->flush();
        $db = $manager->getConnection();
        $db->beginTransaction();
        try {
            (new SelectiveDatabaseReset())->execute($manager, ['payments']);
            self::fail('Un paiement réel doit être protégé.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('1 paiement(s) en attente', $e->getMessage());
            self::assertStringContainsString('1 paiement(s) en mode réel', $e->getMessage());
        } finally {
            $db->rollBack();
        }
        $db->beginTransaction();
        try {
            (new SelectiveDatabaseReset())->execute($manager, ['email_logs']);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM order_checkout'));
    }

    public function testDefaultSelectionPreservesProtectedConfiguration(): void
    {
        [$manager] = $this->fixture();
        $db = $manager->getConnection();
        $db->beginTransaction();
        try {
            (new SelectiveDatabaseReset())->execute($manager, DatabaseResetCatalog::expand(DatabaseResetCatalog::defaults()));
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM user'));
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM quota'));
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM chapelet_code_format'));
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM syma_business_config'));
        self::assertSame([], $db->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    public function testSelectedAccountsKeepAdministratorsAndQuotaProfiles(): void
    {
        [$manager, $fixture] = $this->fixture();
        $adminId = $fixture['admin']->getId();
        $db = $manager->getConnection();
        $db->beginTransaction();
        try {
            (new SelectiveDatabaseReset())->execute($manager, DatabaseResetCatalog::expand(['resellers', 'commercials', 'zones']));
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM user'));
        self::assertSame($adminId, (int) $db->fetchOne('SELECT id FROM user'));
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM quota'));
        self::assertSame([], $db->fetchAllAssociative('PRAGMA foreign_key_check'));
    }
}
