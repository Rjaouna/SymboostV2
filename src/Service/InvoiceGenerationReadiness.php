<?php

namespace App\Service;

use App\Repository\SimTypeRepository;

class InvoiceGenerationReadiness
{
    /** @var array<string, string> */
    public const REQUIRED_SIM_TYPES = [
        'cartesim05' => 'Carte SIM 5',
        'cartesim10' => 'Carte SIM 10',
        'cartesim15' => 'Carte SIM 15',
        'cartesim20' => 'Carte SIM 20',
    ];

    public function __construct(private readonly SimTypeRepository $simTypeRepository)
    {
    }

    /** @return array<string, string> */
    public function getMissingSimTypes(): array
    {
        $availableCodes = [];
        $simTypes = $this->simTypeRepository->findBy([
            'code' => array_keys(self::REQUIRED_SIM_TYPES),
        ]);

        foreach ($simTypes as $simType) {
            $code = strtolower(trim((string) $simType->getCode()));

            if (isset(self::REQUIRED_SIM_TYPES[$code])) {
                $availableCodes[$code] = true;
            }
        }

        return array_diff_key(self::REQUIRED_SIM_TYPES, $availableCodes);
    }

    public function isReady(): bool
    {
        return [] === $this->getMissingSimTypes();
    }

    /** @param array<string, string>|null $missingSimTypes */
    public function getUnavailableReason(?array $missingSimTypes = null): ?string
    {
        $missingSimTypes ??= $this->getMissingSimTypes();

        if ([] === $missingSimTypes) {
            return null;
        }

        $labels = [];
        foreach ($missingSimTypes as $code => $name) {
            $labels[] = sprintf('%s (%s)', $name, $code);
        }

        return sprintf(
            'Créez d’abord les types de cartes manquants : %s.',
            implode(', ', $labels)
        );
    }
}
