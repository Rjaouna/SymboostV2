<?php

namespace App\Service;

use App\Entity\User;

final class ResellerDashboardMetrics
{
    /**
     * @return array{pending: int, active: int, validated: int, bonus: int|float, sims: int}
     */
    public function forUser(User $user): array
    {
        $metrics = [
            'pending' => 0,
            'active' => 0,
            'validated' => 0,
            'bonus' => $this->normalizeNumber($user->getTotalBonus()),
            'sims' => 0,
        ];

        foreach ($user->getCommandes() as $order) {
            match ($order->getStatus()) {
                'en_attente' => ++$metrics['pending'],
                'en_cours' => ++$metrics['active'],
                'validee' => $this->addValidatedOrder($metrics, (int) ($order->getQtevalidee() ?? 0)),
                default => null,
            };
        }

        return $metrics;
    }

    /** @param array{pending: int, active: int, validated: int, bonus: int|float, sims: int} $metrics */
    private function addValidatedOrder(array &$metrics, int $quantity): null
    {
        ++$metrics['validated'];
        $metrics['sims'] += $quantity;

        return null;
    }

    private function normalizeNumber(?string $value): int|float
    {
        $number = is_numeric($value) ? (float) $value : 0.0;

        return floor($number) === $number ? (int) $number : $number;
    }
}
