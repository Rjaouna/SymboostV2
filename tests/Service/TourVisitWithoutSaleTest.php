<?php

namespace App\Tests\Service;

use App\Entity\Commande;
use App\Service\{CommercialVisitCompletion, TourneeHistoryRecorder, TourVisitWithoutSale};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class TourVisitWithoutSaleTest extends TestCase
{
    public function testPendingOrdersPreventVisitAndReasonIsArchivedAfterTheyAreResolved(): void
    {
        $manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($manager);
        $db = $manager->getConnection();
        $db->executeStatement('CREATE TABLE tournee_client_history (id INTEGER PRIMARY KEY AUTOINCREMENT, tournee_id INTEGER NOT NULL, client_id INTEGER, client_name VARCHAR(170) NOT NULL, company_name VARCHAR(50), client_code VARCHAR(50), city VARCHAR(50), visited INTEGER NOT NULL, visited_at DATETIME, recorded_at DATETIME NOT NULL, visit_reason VARCHAR(80), visit_comment TEXT, UNIQUE(tournee_id, client_id))');
        $fixture = AsyncUiEnvironment::seed($manager);
        $history = new TourneeHistoryRecorder($manager);
        $history->recordAssignments($fixture['tour'], [$fixture['reseller']]);
        $service = new TourVisitWithoutSale($manager, new CommercialVisitCompletion($manager, $history), $history);
        $tourId = $fixture['tour']->getId(); $clientId = $fixture['reseller']->getId();
        try {
            $service->finish($fixture['tour'], $clientId, 'stock', null);
            self::fail('Les commandes en attente doivent bloquer la visite sans vente.');
        } catch (\DomainException $error) {
            self::assertStringContainsString('commande', $error->getMessage());
        }
        self::assertSame(0, (int) $db->fetchOne('SELECT visited FROM tournee_client_history'));
        $manager->createQuery('UPDATE '.Commande::class.' o SET o.status = :status')->setParameter('status', 'annulee')->execute();
        $tour = $manager->find(\App\Entity\Tournee::class, $tourId);
        try {
            $service->finish($tour, $clientId, 'autre', '  ');
            self::fail('Le commentaire est obligatoire pour Autre.');
        } catch (\DomainException) {
            self::assertSame(0, (int) $db->fetchOne('SELECT visited FROM tournee_client_history'));
        }
        $service->finish($tour, $clientId, 'absent', 'À rappeler mardi');
        $row = $db->fetchAssociative('SELECT visited, visit_reason, visit_comment, visited_at FROM tournee_client_history');
        self::assertSame(1, (int) $row['visited']);
        self::assertSame('absent', $row['visit_reason']);
        self::assertSame('À rappeler mardi', $row['visit_comment']);
        self::assertNotNull($row['visited_at']);
        self::assertTrue($tour->isCompleted());
        self::assertNull($manager->find(\App\Entity\User::class, $clientId)->getTournee());
        self::assertFalse($manager->find(\App\Entity\User::class, $clientId)->isDelivered());
    }
}
