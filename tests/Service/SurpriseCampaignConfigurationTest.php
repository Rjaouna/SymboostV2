<?php

namespace App\Tests\Service;

use App\Entity\SimType;
use App\Entity\SurpriseCampaign;
use App\Repository\SimTypeRepository;
use App\Repository\UserRepository;
use App\Service\SurpriseCampaignConfiguration;
use PHPUnit\Framework\TestCase;

final class SurpriseCampaignConfigurationTest extends TestCase
{
    public function testWizardRejectsSkippedStepsAndMalformedDates(): void
    {
        $service = $this->configuration();
        try {
            $service->saveStep(new SurpriseCampaign(), 3, []);
            self::fail('A skipped step must be rejected.');
        } catch (\DomainException $error) { self::assertStringContainsString('étapes précédentes', $error->getMessage()); }
        $campaign = (new SurpriseCampaign())->setCompletedStep(1);
        $this->expectException(\DomainException::class);
        $service->saveStep($campaign, 2, ['startDate' => '2026-02-30', 'endDate' => '2026-10-21', 'dailyStart' => '08:00', 'dailyEnd' => '18:00']);
    }

    public function testValidWizardPreservesSelectionsAndUsesParisInclusiveEndDate(): void
    {
        $service = $this->configuration();
        $campaign = new SurpriseCampaign();
        $service->saveStep($campaign, 1, ['name' => 'Surprises octobre', 'simType' => 1, 'quantity' => 2]);
        $service->saveStep($campaign, 2, ['startDate' => '2026-10-14', 'endDate' => '2026-10-21', 'dailyStart' => '08:00', 'dailyEnd' => '18:00']);
        $service->saveStep($campaign, 3, ['appearancesPerDay' => 3, 'displayMinutes' => 10, 'claimMinutes' => 5]);
        $service->saveStep($campaign, 4, ['maxWinners' => 3, 'maxWinsPerReseller' => 1, 'audience' => 'all']);
        $service->validateActivation($campaign, new \DateTimeImmutable('2026-10-14 12:00:00+02:00'));
        self::assertSame(4, $campaign->getCompletedStep());
        self::assertSame(2, $campaign->getQuantity());
        self::assertSame('2026-10-22 00:00', $campaign->getEndsAt()->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'));
        self::assertSame('all', $campaign->getAudience());
    }

    public function testOverlappingOrUnclaimableWindowsAreRejected(): void
    {
        $campaign = (new SurpriseCampaign())->setCompletedStep(2)->setDailyStart('08:00')->setDailyEnd('08:15');
        $this->expectException(\DomainException::class);
        $this->configuration()->saveStep($campaign, 3, ['appearancesPerDay' => 3, 'displayMinutes' => 10, 'claimMinutes' => 5]);
    }

    private function configuration(): SurpriseCampaignConfiguration
    {
        $types = $this->createMock(SimTypeRepository::class);
        $types->method('find')->willReturn((new SimType())->setNom('Carte Sim 5')->setCode('cartesim05')->setPrix('1.50'));
        return new SurpriseCampaignConfiguration($types, $this->createMock(UserRepository::class));
    }
}
