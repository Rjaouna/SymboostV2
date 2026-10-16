<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;

/** Presentation state and per-session duplicate protection; no order is saved here. */
final class ResellerOrderWizard
{
    private const SESSION_KEY = 'reseller_order_wizard';

    public function context(Request $request, array $options): array
    {
        $input = $request->isMethod('POST') ? $request->request : $request->query;
        $draft = $input->getString('_draft');
        $drafts = $this->drafts($request);
        if (!isset($drafts[$draft]) && $request->isMethod('GET')) {
            $draft = bin2hex(random_bytes(16));
            $drafts[$draft] = ['created' => time(), 'order' => null];
            $request->getSession()->set(self::SESSION_KEY, array_slice($drafts, -10, null, true));
        }

        $selected = null;
        $typeId = $input->getInt('simType');
        foreach ($options as $option) {
            if ($option['type']->getId() === $typeId) { $selected = $option; break; }
        }
        $quantity = max(0, $input->getInt('quantity'));
        $step = max(1, min(3, $input->getInt('step', 1)));
        $error = '';
        if ($step > 1 && ($selected === null || $selected['remaining'] < 1)) {
            $step = 1;
            $error = 'Choisissez un type de carte SIM avec un quota disponible.';
        } elseif ($step === 3 && ($quantity < 1 || $quantity > $selected['remaining'])) {
            $step = 2;
            $error = 'Vérifiez la quantité : votre quota disponible a peut-être changé.';
        }
        $price = $selected ? (float) str_replace(',', '.', (string) $selected['type']->getPrix()) : 0;

        return [
            'order_options' => $options,
            'wizard_step' => $step,
            'wizard_error' => $error,
            'wizard_params' => ['_draft' => $draft, 'simType' => $typeId, 'quantity' => $quantity],
            'selected_option' => $selected,
            'order_quantity' => $quantity,
            'order_sim_quantity' => $quantity * 5,
            'order_unit_price' => $price,
            'order_total' => $quantity * 5 * $price,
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

    private function drafts(Request $request): array
    {
        return array_filter($request->getSession()->get(self::SESSION_KEY, []),
            static fn (array $draft): bool => $draft['created'] > time() - 7200);
    }
}
