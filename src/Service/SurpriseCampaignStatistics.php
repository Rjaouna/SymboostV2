<?php

namespace App\Service;

use App\Entity\SurpriseCampaign;
use Doctrine\DBAL\Connection;

final class SurpriseCampaignStatistics
{
    public function __construct(private readonly Connection $connection) {}

    /** @return array{appearances: int, participants: int, logins: int, visits: int, connected: int, averageLogins: float, conversion: float} */
    public function forCampaign(SurpriseCampaign $campaign): array
    {
        $participation = $this->connection->fetchAssociative('SELECT COUNT(*) AS appearances, COUNT(DISTINCT reseller_id) AS participants FROM surprise_appearance WHERE campaign_id = ?', [$campaign->getId()]);
        $activity = ['logins' => 0, 'visits' => 0, 'connected' => 0];
        if ($campaign->getStartsAt() !== null && $campaign->getEndsAt() !== null) {
            $sql = 'SELECT COALESCE(SUM(a.logins), 0) AS logins, COALESCE(SUM(a.dashboard_visits), 0) AS visits, COUNT(DISTINCT a.reseller_id) AS connected FROM surprise_activity_daily a JOIN user u ON u.id = a.reseller_id';
            $parameters = [];
            if ($campaign->getAudience() === 'selected') {
                $sql .= ' JOIN surprise_campaign_reseller r ON r.user_id = a.reseller_id AND r.surprise_campaign_id = ?';
                $parameters[] = $campaign->getId();
            }
            $timezone = new \DateTimeZone($campaign->getTimezone());
            $sql .= " WHERE u.type = 'Revendeur' AND a.day >= ? AND a.day <= ?";
            $parameters[] = $campaign->getStartsAt()->setTimezone($timezone)->format('Y-m-d');
            $parameters[] = $campaign->getEndsAt()->modify('-1 second')->setTimezone($timezone)->format('Y-m-d');
            $activity = $this->connection->fetchAssociative($sql, $parameters) ?: $activity;
        }
        $appearances = (int) ($participation['appearances'] ?? 0);
        $connected = (int) $activity['connected'];
        return [
            'appearances' => $appearances, 'participants' => (int) ($participation['participants'] ?? 0),
            'logins' => (int) $activity['logins'], 'visits' => (int) $activity['visits'], 'connected' => $connected,
            'averageLogins' => $connected > 0 ? round((int) $activity['logins'] / $connected, 1) : 0.0,
            'conversion' => $appearances > 0 ? round($campaign->getWinsCount() / $appearances * 100, 1) : 0.0,
        ];
    }
}
