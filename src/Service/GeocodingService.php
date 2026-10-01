<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class GeocodingService
{
    private const BASE_URL = 'https://api-adresse.data.gouv.fr/search/';

    public function __construct(private readonly HttpClientInterface $client)
    {
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    public function geocode(string $address): ?array
    {
        $address = trim($address);

        if ($address === '') {
            return null;
        }

        try {
            $response = $this->client->request('GET', self::BASE_URL, [
                'query' => [
                    'q' => $address,
                    'limit' => 1,
                ],
                'headers' => [
                    'Accept' => 'application/json',
                    'User-Agent' => 'SYM Boost/1.0',
                ],
                'timeout' => 5,
            ]);
            $data = $response->toArray(false);
        } catch (ExceptionInterface) {
            return null;
        }

        $coordinates = $data['features'][0]['geometry']['coordinates'] ?? null;

        if (!is_array($coordinates)
            || !isset($coordinates[0], $coordinates[1])
            || !is_numeric($coordinates[0])
            || !is_numeric($coordinates[1])) {
            return null;
        }

        $longitude = (float) $coordinates[0];
        $latitude = (float) $coordinates[1];

        if ($longitude < -180 || $longitude > 180 || $latitude < -90 || $latitude > 90) {
            return null;
        }

        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }

    public function updateCoordinates(User $user): bool
    {
        $address = $this->buildAddress($user);

        if ($address === null) {
            return false;
        }

        $coordinates = $this->geocode($address);

        if ($coordinates === null) {
            return false;
        }

        $user->setLatitude($coordinates['latitude']);
        $user->setLongitude($coordinates['longitude']);

        return true;
    }

    public function buildAddress(User $user): ?string
    {
        $parts = array_values(array_unique(array_filter(array_map(
            static fn (?string $part): string => trim((string) $part),
            [$user->getAdresse(), $user->getVille(), $user->getPays()]
        ))));

        return $parts === [] ? null : implode(', ', $parts);
    }
}
