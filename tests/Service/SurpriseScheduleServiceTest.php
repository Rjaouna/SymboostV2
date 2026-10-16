<?php

namespace App\Tests\Service;

use App\Entity\SurpriseCampaign;
use App\Service\SurpriseScheduleService;
use PHPUnit\Framework\TestCase;

final class SurpriseScheduleServiceTest extends TestCase
{
    public function testDailyPlanIsStableIndependentAndDoesNotMoveAtLateLogin(): void
    {
        $campaign = $this->campaign();
        $scheduler = new SurpriseScheduleService();
        $morning = $scheduler->windows($campaign, 12, new \DateTimeImmutable('2026-10-14 07:00:00+02:00'));
        $evening = $scheduler->windows($campaign, 12, new \DateTimeImmutable('2026-10-14 17:00:00+02:00'));
        self::assertEquals($morning, $evening);
        self::assertNotEquals($morning, $scheduler->windows($campaign, 13, new \DateTimeImmutable('2026-10-14')));
        self::assertCount(3, $morning);
        $previousEnd = new \DateTimeImmutable('2026-10-14 08:00:00+02:00');
        foreach ($morning as $window) {
            self::assertGreaterThanOrEqual($previousEnd, $window['start']);
            self::assertLessThanOrEqual(new \DateTimeImmutable('2026-10-14 18:00:00+02:00'), $window['end']);
            self::assertSame(600, $window['end']->getTimestamp() - $window['start']->getTimestamp());
            self::assertSame(300, $window['claimUntil']->getTimestamp() - $window['start']->getTimestamp());
            $previousEnd = $window['end'];
        }
    }

    public function testOutsidePeriodAndImpossibleSchedulesProduceNoWindows(): void
    {
        $campaign = $this->campaign();
        $scheduler = new SurpriseScheduleService();
        self::assertSame([], $scheduler->windows($campaign, 12, new \DateTimeImmutable('2026-10-13')));
        self::assertSame([], $scheduler->windows($campaign, 12, new \DateTimeImmutable('2026-10-16')));
        $campaign->setDailyEnd('08:20');
        self::assertSame([], $scheduler->windows($campaign, 12, new \DateTimeImmutable('2026-10-14')));
    }

    public function testClaimDeadlineNeverExceedsVisibilityOrCampaignEnd(): void
    {
        $campaign = $this->campaign()->setClaimMinutes(30)->setEndsAt(new \DateTimeImmutable('2026-10-14 12:00:00+02:00'));
        foreach ((new SurpriseScheduleService())->windows($campaign, 1, new \DateTimeImmutable('2026-10-14')) as $window) {
            self::assertEquals($window['end'], $window['claimUntil']);
            self::assertLessThanOrEqual($campaign->getEndsAt(), $window['end']);
        }
    }

    private function campaign(): SurpriseCampaign
    {
        return (new SurpriseCampaign())->setStartsAt(new \DateTimeImmutable('2026-10-14 00:00:00+02:00'))
            ->setEndsAt(new \DateTimeImmutable('2026-10-16 00:00:00+02:00'));
    }
}
