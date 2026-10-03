<?php

namespace App\Service;

final class MonthlyUsageResetResult
{
    public function __construct(
        public readonly int $usersReset,
        public readonly int $notificationsSent,
        public readonly int $notificationsFailed,
    ) {
    }
}
