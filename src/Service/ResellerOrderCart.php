<?php

namespace App\Service;

final class ResellerOrderCart
{
    public function quote(array $lines): array
    {
        $quote = [];
        foreach ($lines as $line) $quote[$line['type']->getId()] = [$line['quantity'], $line['baseUnitPriceCents'], $line['unitPriceCents'], $line['discountBasisPoints'], $line['cardsPerBundle']];
        ksort($quote);
        return $quote;
    }
    /** @return list<array> */
    public function select(array $input, array $options, bool $quantitiesRequired = true): array
    {
        if (isset($input['simType']) && !is_scalar($input['simType'])) { throw new \DomainException('La sélection de cartes est invalide.'); }
        $quantities = $input['quantities'] ?? (isset($input['simType']) ? [(string) $input['simType'] => $input['quantity'] ?? 0] : []);
        if (!is_array($quantities)) { throw new \DomainException('Les quantités sont invalides.'); }
        $ids = $input['types'] ?? (isset($input['simType']) && $input['simType'] !== '' ? [$input['simType']] : null);
        // In the combined catalogue a positive quantity selects the product.
        // Explicit type lists remain supported for confirmed and older requests.
        if ($ids === null) {
            $ids = [];
            foreach ($quantities as $id => $value) {
                if (!ctype_digit((string) $id) || !is_scalar($value)) { throw new \DomainException('Les quantités sont invalides.'); }
                if ($value === '') { $quantities[$id] = 0; continue; }
                $quantity = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
                if ($quantity === false || $quantity > 0) { $ids[] = (string) $id; }
            }
        }
        if (!is_array($ids) || !is_array($quantities) || count($ids) > count($options)) { throw new \DomainException('La sélection de cartes est invalide.'); }
        $catalog = [];
        foreach ($options as $option) { $catalog[$option['type']->getId()] = $option; }
        $lines = $used = [];
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id) || !isset($catalog[(int) $id]) || isset($lines[(int) $id])) { throw new \DomainException('Choisissez des types de cartes disponibles et distincts.'); }
            $option = $catalog[(int) $id];
            if ($option['remaining'] < 1) { throw new \DomainException($option['type']->getNom().' : '.($option['reason'] ?? 'Quota épuisé').'.'); }
            $value = $quantities[(int) $id] ?? 0;
            $quantity = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]) : false;
            if (!$quantitiesRequired && $quantity === false) { $quantity = 0; }
            if ($quantity === false || ($quantitiesRequired && $quantity < 1)) { throw new \DomainException('Indiquez un nombre entier de chapelets pour '.$option['type']->getNom().'.'); }
            $bucket = $option['type']->getId();
            $used[$bucket] = ($used[$bucket] ?? 0) + $quantity;
            if ($quantitiesRequired && $used[$bucket] > $option['remaining']) { throw new \DomainException('Quota insuffisant pour '.$option['type']->getNom().' : '.$option['remaining'].' chapelet(s) disponible(s).'); }
            $price = str_replace(',', '.', trim((string) $option['type']->getPrix()));
            if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $price)) { throw new \DomainException('Le tarif de '.$option['type']->getNom().' doit être vérifié par votre distributeur.'); }
            $base = $option['baseUnitPriceCents'] ?? (int) round((float) $price * 100);
            $cents = $option['unitPriceCents'] ?? $base;
            $size = $option['type']->getCardsPerBundle();
            $lines[(int) $id] = $option + ['quantity' => $quantity, 'cardsPerBundle' => $size, 'simQuantity' => $quantity * $size,
                'baseUnitPriceCents' => $base, 'discountBasisPoints' => 0, 'unitPriceCents' => $cents, 'totalCents' => $quantity * $size * $cents];
        }
        if ($lines === []) { throw new \DomainException('Ajoutez au moins un chapelet pour continuer.'); }
        if (array_sum(array_column($lines, 'totalCents')) > 9007199254740991) throw new \DomainException('Le montant de cette commande dépasse le maximum autorisé.');
        ksort($lines);
        return array_values($lines);
    }
}
