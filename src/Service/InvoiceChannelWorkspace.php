<?php

namespace App\Service;

use App\Entity\{Commande, Facture};
use App\Repository\FactureRepository;

/** Read-only navigation over existing documents. An invoice may contain both channels. */
final class InvoiceChannelWorkspace
{
    public const CHANNELS = ['symboost' => 'SYMBOOST', 'local' => 'Local', 'unknown' => 'Non déterminé'];

    public function __construct(private readonly FactureRepository $invoices) {}

    /** @return array{channels: array, zones: array, documents: array} */
    public function build(?string $channel = null, ?string $zone = null, string $search = '', string $payment = '', string $from = '', string $to = ''): array
    {
        $channels = [];
        foreach (self::CHANNELS as $key => $label) $channels[$key] = ['label' => $label, 'count' => 0, 'ht' => 0, 'mixed' => 0];
        $zones = $documents = [];
        foreach ($this->invoices->findForChannelWorkspace() as $invoice) {
            $classification = $this->classify($invoice);
            foreach ($classification as $key => $areas) {
                ++$channels[$key]['count'];
                $channels[$key]['ht'] += (int) round(($invoice->getMontantHT() ?? 0) * 100);
                if (count($classification) > 1) ++$channels[$key]['mixed'];
                if ($key !== $channel) continue;
                foreach ($areas as $areaKey => $area) {
                    $zones[$areaKey] ??= $area + ['count' => 0, 'ht' => 0, 'shared' => 0];
                    ++$zones[$areaKey]['count'];
                    $zones[$areaKey]['ht'] += (int) round(($invoice->getMontantHT() ?? 0) * 100);
                    if (count($areas) > 1 || count($classification) > 1) ++$zones[$areaKey]['shared'];
                    if ($zone === $areaKey && $this->matches($invoice, $search, $payment, $from, $to)) $documents[] = $invoice;
                }
            }
        }
        uasort($zones, static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
        return compact('channels', 'zones', 'documents');
    }

    /** Mixed documents appear in both channels with their full, unchanged accounting amount. */
    public function classify(Facture $invoice): array
    {
        $source = $invoice->getType() === 'AVV' && $invoice->getFactureOrigine()
            ? $invoice->getFactureOrigine() : $invoice;
        $byChannel = [];
        foreach ($source->getOrderLinks() as $link) {
            $order = $link->getOrder();
            $channel = match ($order->getCanalVente()) {
                Commande::CANAL_CLIENT => 'symboost',
                Commande::CANAL_COMPTOIR, Commande::CANAL_TERRAIN => 'local',
                default => 'unknown',
            };
            $zone = $order->getFieldTour()?->getZone() ?? $source->getClient()?->getCodeZone();
            $key = $zone?->getId() ? 'z'.$zone->getId() : 'unknown';
            $byChannel[$channel][$key] = ['key' => $key, 'label' => $zone?->getNom() ?: 'Zone non renseignée'];
        }
        if ($byChannel === []) {
            $zone = $source->getClient()?->getCodeZone();
            $key = $zone?->getId() ? 'z'.$zone->getId() : 'unknown';
            return ['unknown' => [$key => ['key' => $key, 'label' => $zone?->getNom() ?: 'Zone non renseignée']]];
        }
        return $byChannel;
    }

    private function matches(Facture $invoice, string $search, string $payment, string $from, string $to): bool
    {
        $client = $invoice->getClient();
        $text = implode(' ', [$invoice->getNumeroFacture(), $client?->getNomSociete(), $client?->getNomResponsable(), $client?->getCodeClient()]);
        if ($search !== '' && !str_contains(mb_strtolower($text), mb_strtolower($search))) return false;
        $paid = $invoice->getStatutPaiement() === 'Payé' || $invoice->isSoldeeParAvoir();
        if ($payment === 'paid' && (!$paid || $invoice->getType() === 'AVV')) return false;
        if ($payment === 'pending' && ($paid || $invoice->getType() === 'AVV')) return false;
        $date = $invoice->getCreatedAt()?->format('Y-m-d');
        if ($from !== '' && (!$date || $date < $from)) return false;
        if ($to !== '' && (!$date || $date > $to)) return false;
        return true;
    }
}
