<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\SimTypeRepository;
use Symfony\Component\Asset\Packages;

final class ResellerQuotaSummary
{
    public function __construct(private readonly SimOrderAvailability $availability, private readonly SimTypeRepository $types,
        private readonly SimTypeVisuals $visuals, private readonly Packages $assets) {}

    public function forUser(User $user): array
    {
        $quota = $user->getQuotas();
        $rows = [];
        if ($quota !== null) foreach ($this->types->findCatalogWithQuotas() as $type) {
            if (!$this->availability->isOrderable($type)) { continue; }
            $balance = $this->availability->getQuotaBalance($user, $type);
            $option = $this->availability->option($user, $type);
            $balance['remaining'] = $option['remaining'];
            $rows[] = ['id' => $type->getId(), 'name' => $type->getNom(), 'operator' => $type->getOperator(), 'cardsPerBundle' => $type->getCardsPerBundle(),
                'image' => $this->assets->getUrl($this->visuals->path($type)), 'reason' => $option['reason']] + $balance;
        }
        $remaining = array_sum(array_column($rows, 'remaining'));
        return ['assigned' => $quota !== null, 'name' => $quota?->getNom() ?: 'Non attribué',
            'discountPercentage' => $quota?->getDiscountPercentage() ?? '0.00',
            'state' => $quota === null ? 'unassigned' : ($remaining === 0 ? 'exhausted' : 'available'), 'totalRemaining' => $remaining,
            'totalSimRemaining' => array_sum(array_map(static fn (array $row): int => $row['remaining'] * $row['cardsPerBundle'], $rows)), 'rows' => $rows];
    }
}
