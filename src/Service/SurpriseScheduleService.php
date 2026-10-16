<?php

namespace App\Service;

use App\Entity\SurpriseCampaign;

final class SurpriseScheduleService
{
    /** @return list<array{number: int, day: string, start: \DateTimeImmutable, end: \DateTimeImmutable, claimUntil: \DateTimeImmutable}> */
    public function windows(SurpriseCampaign $campaign, int $resellerId, \DateTimeImmutable $date): array
    {
        if ($campaign->getStartsAt() === null || $campaign->getEndsAt() === null) { return []; }
        $timezone = new \DateTimeZone($campaign->getTimezone());
        $day = $date->setTimezone($timezone)->format('Y-m-d');
        $start = max(new \DateTimeImmutable($day.' '.$campaign->getDailyStart(), $timezone), $campaign->getStartsAt());
        $end = min(new \DateTimeImmutable($day.' '.$campaign->getDailyEnd(), $timezone), $campaign->getEndsAt());
        $duration = $campaign->getDisplayMinutes() * 60;
        $count = $campaign->getAppearancesPerDay();
        $available = $end->getTimestamp() - $start->getTimestamp();
        if ($duration < 1 || $count < 1 || $available < $duration * $count) { return []; }

        // A private campaign seed fixes each reseller's full daily plan, including past slots.
        $windows = [];
        for ($index = 0; $index < $count; ++$index) {
            $bucketStart = (int) floor($available * $index / $count);
            $bucketEnd = (int) floor($available * ($index + 1) / $count);
            $digest = hash_hmac('sha256', $resellerId.'|'.$day.'|'.$campaign->getScheduleVersion().'|'.$index, $campaign->getRandomSeed(), true);
            $random = unpack('N', substr($digest, 0, 4))[1];
            $offset = $bucketStart + $random % ($bucketEnd - $bucketStart - $duration + 1);
            $begins = (new \DateTimeImmutable('@'.($start->getTimestamp() + $offset)))->setTimezone(new \DateTimeZone('UTC'));
            $finishes = $begins->modify('+'.$duration.' seconds');
            $windows[] = ['number' => $index, 'day' => $day, 'start' => $begins, 'end' => $finishes, 'claimUntil' => min($finishes, $begins->modify('+'.$campaign->getClaimMinutes().' minutes'))];
        }
        return $windows;
    }
}
