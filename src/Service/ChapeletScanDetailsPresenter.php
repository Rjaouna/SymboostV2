<?php

namespace App\Service;

use App\Entity\CarteSim;
use App\Entity\Chapelet;

final class ChapeletScanDetailsPresenter
{
    /**
     * @param iterable<CarteSim> $cartesSim
     *
     * @return array{code: string, type: string, cards: list<string>}
     */
    public function present(Chapelet $chapelet, iterable $cartesSim): array
    {
        $cards = [];

        foreach ($cartesSim as $carteSim) {
            $serialNumber = $carteSim->getSerialNumber();

            if ($serialNumber !== null && $serialNumber !== '') {
                $cards[] = $serialNumber;
            }
        }

        return [
            'code' => $chapelet->getCodeChapelet() ?? '',
            'type' => $chapelet->getTypeCartes()?->getNom() ?? 'Type non renseigné',
            'cards' => $cards,
        ];
    }
}
