<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\GeocodingService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GeocodingServiceTest extends TestCase
{
    public function testItUpdatesAClientFromTheFrenchAddressApiResponse(): void
    {
        $client = new MockHttpClient(new MockResponse(json_encode([
            'features' => [[
                'geometry' => [
                    'coordinates' => [2.841247, 50.67645],
                ],
            ]],
        ], JSON_THROW_ON_ERROR)));
        $service = new GeocodingService($client);
        $user = (new User())
            ->setAdresse('325 rue du bac Erquinghem-Lys')
            ->setVille('fr')
            ->setPays('France');

        self::assertTrue($service->updateCoordinates($user));
        self::assertSame(50.67645, $user->getLatitude());
        self::assertSame(2.841247, $user->getLongitude());
        self::assertSame(
            '325 rue du bac Erquinghem-Lys, fr, France',
            $service->buildAddress($user)
        );
    }

    public function testItDoesNotChangeCoordinatesWhenNoAddressMatches(): void
    {
        $client = new MockHttpClient(new MockResponse('{"features": []}'));
        $service = new GeocodingService($client);
        $user = (new User())
            ->setAdresse('Adresse inconnue')
            ->setLatitude(48.0)
            ->setLongitude(2.0);

        self::assertFalse($service->updateCoordinates($user));
        self::assertSame(48.0, $user->getLatitude());
        self::assertSame(2.0, $user->getLongitude());
    }

    public function testItRejectsAnEmptyAddressWithoutCallingTheApi(): void
    {
        $client = new MockHttpClient(static function (): MockResponse {
            self::fail('Aucune requête HTTP ne doit être envoyée pour une adresse vide.');
        });
        $service = new GeocodingService($client);

        self::assertFalse($service->updateCoordinates(new User()));
    }
}
