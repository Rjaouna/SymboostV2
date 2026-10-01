<?php

namespace App\Service;

final class SimTypeCatalog
{
    /**
     * @var array<string, array{nom: string, prix: string, createdAt: string, updatedAt: string}>
     */
    private const TYPES = [
        'cartesim05' => [
            'nom' => 'Carte Sim 5',
            'prix' => '3.00',
            'createdAt' => '2024-12-28 18:29:49',
            'updatedAt' => '2025-09-05 16:54:00',
        ],
        'cartesim10' => [
            'nom' => 'Carte Sim 10',
            'prix' => '5.00',
            'createdAt' => '2024-12-28 18:30:03',
            'updatedAt' => '2025-09-05 16:54:18',
        ],
        'cartesim15' => [
            'nom' => 'Carte Sim 15',
            'prix' => '7.00',
            'createdAt' => '2024-12-28 18:30:17',
            'updatedAt' => '2025-09-05 16:54:36',
        ],
        'cartesim20' => [
            'nom' => 'Carte Sim 20',
            'prix' => '12.00',
            'createdAt' => '2024-12-28 18:30:32',
            'updatedAt' => '2025-09-05 16:54:45',
        ],
        'carteoffert' => [
            'nom' => 'Cartes offerts',
            'prix' => '0.00',
            'createdAt' => '2024-12-28 18:30:45',
            'updatedAt' => '2025-04-14 17:56:54',
        ],
    ];

    /**
     * @return array<string, array{nom: string, prix: string, createdAt: string, updatedAt: string}>
     */
    public static function all(): array
    {
        return self::TYPES;
    }
}
