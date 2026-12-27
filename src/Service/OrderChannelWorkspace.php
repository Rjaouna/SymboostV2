<?php

namespace App\Service;

use App\Entity\Commande;
use App\Repository\CommandeRepository;

final class OrderChannelWorkspace
{
    public const CHANNELS = ['symboost' => 'SYMBOOST', 'local' => 'Local', 'unknown' => 'Non déterminé'];

    public function __construct(private readonly CommandeRepository $orders) {}

    /** Accept links generated with a zone prefix and older numeric links. */
    public static function zoneId(string $key): ?int
    {
        return preg_match('/^z?([1-9][0-9]*)$/D', $key, $matches) ? (int) $matches[1] : null;
    }

    /** @return array<string, array{count: int, ht: int, zones: array}> */
    public function overview(): array
    {
        $channels = [];
        foreach (self::CHANNELS as $key => $label) {
            $channels[$key] = ['count' => 0, 'ht' => 0, 'zones' => []];
        }
        foreach ($this->orders->findForChannelOverview() as $order) {
            $channel = match ($order->getCanalVente()) {
                Commande::CANAL_CLIENT => 'symboost',
                Commande::CANAL_TERRAIN, Commande::CANAL_COMPTOIR => 'local',
                default => 'unknown',
            };
            $zone = $order->getFieldTour()?->getZone() ?? $order->getUser()?->getCodeZone();
            $key = $zone?->getId() ? 'z'.$zone->getId() : 'unknown';
            $amount = $order->getStatus() === 'annulee' ? 0 : $order->getDisplayHtCents();
            ++$channels[$channel]['count'];
            $channels[$channel]['ht'] += $amount;
            $channels[$channel]['zones'][$key] ??= ['label' => $zone?->getNom() ?: 'Zone non renseignée', 'count' => 0, 'ht' => 0];
            ++$channels[$channel]['zones'][$key]['count'];
            $channels[$channel]['zones'][$key]['ht'] += $amount;
        }
        foreach ($channels as &$channel) {
            uasort($channel['zones'], static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
        }
        return $channels;
    }

    public function filteredHt(array $filters, int $total): int
    {
        $cents = 0;
        for ($offset = 0; $offset < $total; $offset += 200) {
            foreach ($this->orders->findForOperations($filters, 200, $offset) as $order) {
                if ($order->getStatus() !== 'annulee') $cents += $order->getDisplayHtCents();
            }
        }
        return $cents;
    }
}
