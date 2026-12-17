<?php

namespace App\Tests\Service;

use App\Entity\OrderCheckout;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class PendingPaymentSummaryTest extends TestCase
{
    public function testPendingTotalsAreGroupedByUser(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = SurpriseGiftEnvironment::manager($db);
        SurpriseGiftEnvironment::schema($manager);
        $user = SurpriseGiftEnvironment::reseller($manager, 'pending@example.test');
        $other = SurpriseGiftEnvironment::reseller($manager, 'other@example.test');
        $manager->persist(new OrderCheckout($user, str_repeat('a', 32), [], false));
        $manager->persist(new OrderCheckout($other, str_repeat('b', 32), [], true));
        $manager->flush();
        $rows = $manager->createQuery(
            'SELECT IDENTITY(c.user) AS userId, COUNT(c.id) AS paymentCount, SUM(c.amountCents) AS totalCents
             FROM App\Entity\OrderCheckout c WHERE c.status = :status GROUP BY c.user'
        )->setParameter('status', 'pending')->getArrayResult();
        self::assertCount(2, $rows);
        self::assertSame(1, (int) $rows[0]['paymentCount']);
    }
}