<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\HttpFoundation\Request;

/** Presentation state and per-session duplicate protection; no order is saved here. */
final class ResellerOrderWizard
{
    private const SESSION_KEY = 'reseller_order_wizard';

    public function __construct(private readonly ResellerOrderCart $cart = new ResellerOrderCart(), private readonly ?ShippingAddressBook $addresses = null) {}

    public function context(Request $request, array $options, ?User $user = null): array
    {
        $input = $request->isMethod('POST') ? $request->request : $request->query;
        $draft = $input->getString('_draft');
        $drafts = $this->drafts($request);
        if (!isset($drafts[$draft]) && $request->isMethod('GET')) {
            $draft = bin2hex(random_bytes(16));
            $drafts[$draft] = ['created' => time(), 'order' => null];
            $request->getSession()->set(self::SESSION_KEY, array_slice($drafts, -10, null, true));
        }

        usort($options, static fn (array $a, array $b): int => (($b['remaining'] > 0) <=> ($a['remaining'] > 0))
            ?: strnatcasecmp((string) $a['type']->getNom(), (string) $b['type']->getNom()));
        $step = max(1, min(2, $input->getInt('step', 1)));
        $error = '';
        $lines = [];
        $valid = false;
        $shippingOptions = $user !== null ? $this->addresses->options($user) : [];
        $shippingChoice = $input->getString('shippingAddress', $this->addresses?->defaultChoice($shippingOptions) ?? '');
        $shipping = null;
        if ($user !== null) {
            try { $shipping = $this->addresses->resolve($user, $shippingChoice); }
            catch (\DomainException $exception) {
                if ($step === 2 || $input->has('shippingAddress')) { $step = 1; $error = $exception->getMessage(); }
            }
        }
        if ($step > 1 || $input->has('quantities') || $input->has('types') || $input->has('simType')) {
            try { $lines = $this->cart->select($input->all(), $options, false); }
            catch (\DomainException $exception) { $step = 1; $error = $exception->getMessage(); }
            if ($error === '') {
                try { $this->cart->select($input->all(), $options); $valid = true; }
                catch (\DomainException $exception) { $step = 1; $error = $exception->getMessage(); }
            }
        }
        $quantities = [];
        $raw = $input->all()['quantities'] ?? [];
        foreach ($options as $option) {
            $id = $option['type']->getId();
            $value = is_array($raw) ? ($raw[$id] ?? 0) : 0;
            $parsed = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]) : false;
            $quantities[$id] = $option['remaining'] > 0 && $parsed !== false ? $parsed : 0;
        }
        foreach ($lines as $line) { if ($line['remaining'] > 0) $quantities[$line['type']->getId()] = $line['quantity']; }
        $lines = array_values(array_filter($lines, static fn (array $line): bool => $line['quantity'] > 0));
        $ids = array_map(static fn (array $line): int => (int) $line['type']->getId(), $lines);
        $quantity = array_sum(array_column($lines, 'quantity'));
        $totalCents = array_sum(array_column($lines, 'totalCents'));
        $baseTotalCents = array_sum(array_map(static fn (array $line): int => $line['simQuantity'] * $line['baseUnitPriceCents'], $lines));
        $discountRates = array_unique(array_column($lines, 'discountBasisPoints'));
        if ($step === 2 && $valid && isset($drafts[$draft])) {
            $drafts[$draft]['quote'] = $this->cart->quote($lines);
            $drafts[$draft]['shipping'] = $shipping;
            $drafts[$draft]['shippingChoice'] = $shippingChoice;
            $request->getSession()->set(self::SESSION_KEY, $drafts);
        }

        return [
            'order_options' => $options,
            'wizard_step' => $step,
            'wizard_error' => $error,
            'order_valid' => $valid,
            'wizard_params' => ['_draft' => $draft, 'types' => $ids, 'quantities' => $quantities, 'shippingAddress' => $shippingChoice],
            'shipping_options' => $shippingOptions, 'shipping_choice' => $shippingChoice, 'shipping_snapshot' => $shipping,
            'order_lines' => $lines,
            'order_selected_ids' => $ids,
            'order_quantities' => $quantities,
            'order_quantity' => $quantity,
            'order_sim_quantity' => array_sum(array_column($lines, 'simQuantity')),
            'order_total' => $totalCents / 100,
            'order_base_total' => $baseTotalCents / 100,
            'order_discount' => ($baseTotalCents - $totalCents) / 100,
            'order_discount_basis_points' => count($discountRates) === 1 ? (int) reset($discountRates) : 0,
        ];
    }

    /** Returns the existing order on a retry, or null for the first confirmation. */
    public function confirmedOrder(Request $request): ?int
    {
        $draft = $request->request->getString('_draft');
        $drafts = $this->drafts($request);
        if (!isset($drafts[$draft])) {
            throw new \DomainException('Cet assistant a expiré. Fermez-le et ouvrez une nouvelle commande.');
        }

        return $drafts[$draft]['order'];
    }

    public function complete(Request $request, int $orderId): void
    {
        $drafts = $this->drafts($request);
        $draft = $request->request->getString('_draft');
        $drafts[$draft]['order'] = $orderId;
        $request->getSession()->set(self::SESSION_KEY, $drafts);
    }

    public function confirmedQuote(Request $request): array
    {
        $quote = $this->drafts($request)[$request->request->getString('_draft')]['quote'] ?? null;
        if (!is_array($quote) || $quote === []) throw new \DomainException('Vérifiez le récapitulatif de votre commande avant de la confirmer.');
        return $quote;
    }

    public function confirmedShipping(Request $request): array
    {
        $draft = $this->drafts($request)[$request->request->getString('_draft')] ?? [];
        if (!is_array($draft['shipping'] ?? null) || ($draft['shippingChoice'] ?? '') !== $request->request->getString('shippingAddress')) {
            throw new \DomainException('Vérifiez votre adresse de livraison dans le récapitulatif avant de confirmer.');
        }
        return $draft['shipping'];
    }

    private function drafts(Request $request): array
    {
        return array_filter($request->getSession()->get(self::SESSION_KEY, []),
            static fn (array $draft): bool => $draft['created'] > time() - 7200);
    }
}
