<?php

namespace App\Tests\Service;

use App\Entity\SurpriseAppearance;
use App\Entity\SurpriseCampaign;
use App\Entity\User;
use App\Service\SurpriseGiftService;
use App\Service\SurpriseScheduleService;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class SurpriseGiftServiceTest extends TestCase
{
    private EntityManager $manager;
    private MockClock $clock;
    private SurpriseGiftService $service;
    private User $user;
    private SurpriseCampaign $campaign;

    protected function setUp(): void
    {
        $this->manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        SurpriseGiftEnvironment::schema($this->manager);
        $this->clock = new MockClock('2026-10-14 10:00:00 UTC');
        $this->user = SurpriseGiftEnvironment::reseller($this->manager, 'gift@example.test');
        $this->campaign = SurpriseGiftEnvironment::campaign($this->manager, $this->clock->now());
        $this->manager->flush();
        $this->service = SurpriseGiftEnvironment::service($this->manager, $this->clock);
        $this->atSlot();
    }

    protected function tearDown(): void { $this->manager->close(); $this->manager->getConnection()->close(); }

    public function testAvailabilityUsesOriginalSlotAndCreatesOneExposureOnly(): void
    {
        $first = $this->service->available($this->user);
        self::assertNotNull($first);
        $this->clock->sleep(60);
        $second = $this->service->available($this->user);
        self::assertSame($first->getId(), $second->getId());
        self::assertSame($first->getClaimUntil(), $second->getClaimUntil());
        self::assertLessThan($this->clock->now(), $first->getStartsAt());
        self::assertSame(1, $this->rowCount('surprise_appearance'));
        self::assertSame(0, $this->rowCount('commande'));
    }

    public function testClaimCreatesFiveSimOrderAndFullyCompensatedDocumentsWithoutQuotaUse(): void
    {
        $appearance = $this->service->available($this->user);
        $win = $this->service->claim($this->user, $appearance->getId());
        self::assertSame(5, $win->getQuantity());
        self::assertSame(1, $win->getChapelets());
        self::assertSame('en_attente', $win->getCommande()->getStatus());
        self::assertSame('client', $win->getCommande()->getCanalVente());
        self::assertTrue($win->getCommande()->isFactured());
        self::assertTrue($win->getCommande()->isGift());
        self::assertSame(12.35, $win->getInvoice()->getMontantHT());
        self::assertSame(2.47, $win->getInvoice()->getMontantTVA());
        self::assertSame(14.82, $win->getInvoice()->getMontantTTC());
        self::assertSame(-14.82, $win->getCreditNote()->getMontantTTC());
        self::assertSame(0.0, $win->getInvoice()->getMontantRestantTtc());
        self::assertSame($win->getInvoice(), $win->getCreditNote()->getFactureOrigine());
        self::assertSame(7, $this->user->getSim5Usage());
        self::assertSame(8, $this->user->getSim10Usage());
        self::assertSame(9, $this->user->getSim15Usage());
        self::assertSame(10, $this->user->getSim20Usage());
        self::assertSame('21.13', $this->user->getTotalBonus());
        self::assertSame(1, $this->rowCount('commande'));
        self::assertSame(2, $this->rowCount('facture'));
        self::assertSame(2, $this->rowCount('ligne_facture'));
        self::assertSame(1, $this->rowCount('surprise_win'));
        self::assertSame(1, $this->campaign->getWinsCount());
    }

    public function testRepeatClaimAfterExhaustionAndExpiryReturnsSameWinAndDocuments(): void
    {
        $this->campaign->setMaxWinners(1);
        $this->manager->flush();
        $appearance = $this->service->available($this->user);
        $first = $this->service->claim($this->user, $appearance->getId());
        self::assertSame('exhausted', $this->campaign->getStatus());
        $this->clock->sleep(86400);
        $second = $this->service->claim($this->user, $appearance->getId());
        self::assertSame($first->getId(), $second->getId());
        self::assertSame($first->getCommande(), $second->getCommande());
        self::assertSame(1, $this->rowCount('commande'));
        self::assertSame(2, $this->rowCount('facture'));
        self::assertSame(1, $this->rowCount('surprise_win'));
    }

    public function testMultipleChapeletsUseTheFrozenHtPricePerSim(): void
    {
        $this->campaign->setQuantity(3);
        $this->campaign->getSimType()->setPrix('999.00');
        $this->manager->flush();
        $appearance = $this->service->available($this->user);
        $win = $this->service->claim($this->user, $appearance->getId());
        self::assertSame(3, $win->getChapelets());
        self::assertSame(15, $win->getCommande()->getQte());
        self::assertSame(37.05, $win->getInvoice()->getMontantHT());
        self::assertSame(7.41, $win->getInvoice()->getMontantTVA());
        self::assertSame('44.46', $win->getCommande()->getTotal());
        self::assertSame(-44.46, $win->getCreditNote()->getMontantTTC());
        self::assertSame(0.0, $win->getInvoice()->getMontantRestantTtc());
    }

    public function testOneWinnerExhaustsGlobalCapForAnotherReseller(): void
    {
        $this->campaign->setMaxWinners(1);
        $other = SurpriseGiftEnvironment::reseller($this->manager, 'other@example.test');
        $this->manager->flush();
        $first = $this->service->available($this->user);
        $otherAppearance = $this->exposure($other);
        $this->service->claim($this->user, $first->getId());
        $this->assertRejected(fn () => $this->service->claim($other, $otherAppearance->getId()));
        self::assertSame(1, $this->rowCount('surprise_win'));
        self::assertSame(1, $this->rowCount('commande'));
    }

    public function testPerResellerLimitPreventsASecondGift(): void
    {
        $first = $this->service->available($this->user);
        $this->service->claim($this->user, $first->getId());
        self::assertNull($this->service->available($this->user));
        $second = $this->exposure($this->user, 9);
        $this->assertRejected(fn () => $this->service->claim($this->user, $second->getId()));
        self::assertSame(1, $this->rowCount('surprise_win'));
    }

    /** @dataProvider invalidClaimProvider */
    public function testInvalidClaimsDoNotCreateOrdersOrDocuments(string $condition): void
    {
        $appearance = $this->service->available($this->user);
        match ($condition) {
            'paused' => $this->campaign->setStatus('paused'),
            'ended' => $this->campaign->setStatus('ended'),
            'version' => $this->campaign->renewSchedule(),
            'unverified' => $this->user->setVerified(false),
            'no-client-code' => $this->user->setCodeClient(''),
            'temporary-password' => $this->user->setMustChangePassword(true),
            'campaign-future' => $this->campaign->setStartsAt($this->clock->now()->modify('+1 hour')),
            'campaign-expired' => $this->campaign->setEndsAt($this->clock->now()),
            'not-selected' => $this->campaign->setAudience('selected'),
            'expired' => $this->clock->modify($appearance->getClaimUntil()->format('Y-m-d H:i:s').' UTC'),
            'too-early' => $this->clock->modify($appearance->getStartsAt()->modify('-1 second')->format('Y-m-d H:i:s').' UTC'),
        };
        $this->manager->flush();
        $this->assertRejected(fn () => $this->service->claim($this->user, $appearance->getId()));
        self::assertSame(0, $this->rowCount('commande'));
        self::assertSame(0, $this->rowCount('facture'));
        self::assertSame(0, $this->rowCount('surprise_win'));
    }

    public static function invalidClaimProvider(): iterable
    {
        foreach (['paused', 'ended', 'version', 'unverified', 'no-client-code', 'temporary-password', 'campaign-future', 'campaign-expired', 'not-selected', 'expired', 'too-early'] as $condition) yield $condition => [$condition];
    }

    public function testAnotherResellerCannotClaimAnAppearanceOrReplayAnExistingWin(): void
    {
        $appearance = $this->service->available($this->user);
        $this->service->claim($this->user, $appearance->getId());
        $other = SurpriseGiftEnvironment::reseller($this->manager, 'outsider@example.test');
        $this->manager->flush();
        $this->assertRejected(fn () => $this->service->claim($other, $appearance->getId()));
        self::assertSame(1, $this->rowCount('commande'));
    }

    public function testFailureDuringFlushRollsBackOrderDocumentsWinCountersAndNumbering(): void
    {
        $appearance = $this->service->available($this->user);
        $this->manager->getEventManager()->addEventListener([Events::onFlush], new class {
            public function onFlush(): void { throw new \RuntimeException('Simulated write failure'); }
        });
        try {
            $this->service->claim($this->user, $appearance->getId());
            self::fail('Expected simulated failure.');
        } catch (\RuntimeException $error) { self::assertSame('Simulated write failure', $error->getMessage()); }
        foreach (['commande', 'facture', 'ligne_facture', 'surprise_win', 'order_number_sequence', 'invoice_number_sequence'] as $table) self::assertSame(0, $this->rowCount($table), $table);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT wins_count FROM surprise_campaign WHERE id = ?', [$this->campaign->getId()]));
        self::assertFalse($this->manager->getConnection()->isTransactionActive());
    }

    public function testSelectedAudienceAndDailyExposureCapAcrossScheduleEdits(): void
    {
        $this->campaign->setAudience('selected')->setResellers([$this->user]);
        $this->manager->flush();
        self::assertNotNull($this->service->available($this->user));
        $this->campaign->renewSchedule();
        $this->manager->flush();
        $this->atSlot();
        self::assertNull($this->service->available($this->user));
        self::assertSame(1, $this->rowCount('surprise_appearance'));
    }

    private function atSlot(): void
    {
        $slot = (new SurpriseScheduleService())->windows($this->campaign, $this->user->getId(), $this->clock->now())[0];
        $this->clock->modify($slot['start']->modify('+90 seconds')->format('Y-m-d H:i:s').' UTC');
    }

    private function exposure(User $user, int $number = 0): SurpriseAppearance
    {
        $now = $this->clock->now();
        $appearance = new SurpriseAppearance($this->campaign, $user, $now->format('Y-m-d'), $number, $now->modify('-1 minute'), $now->modify('+9 minutes'), $now->modify('+4 minutes'), $now);
        $this->manager->persist($appearance);
        $this->manager->flush();
        return $appearance;
    }

    private function rowCount(string $table): int { return (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table); }

    private function assertRejected(callable $action): void
    {
        try { $action(); self::fail('Expected server-side rejection.'); }
        catch (\DomainException $error) { self::assertNotEmpty($error->getMessage()); }
    }
}
