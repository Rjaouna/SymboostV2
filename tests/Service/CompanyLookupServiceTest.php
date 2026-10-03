<?php

namespace App\Tests\Service;

use App\Exception\CompanyLookupUnavailableException;
use App\Exception\CompanyNotFoundException;
use App\Exception\InactiveCompanyException;
use App\Service\CompanyLookupService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CompanyLookupServiceTest extends TestCase
{
    public function testItMapsTheExactEstablishmentReturnedByThePublicApi(): void
    {
        $service = $this->createService([
            'results' => [[
                'siren' => '418166096',
                'nom_raison_sociale' => 'OCTO-TECHNOLOGY',
                'nature_juridique' => '5710',
                'tva' => ['FR16418166096'],
                'siege' => [
                    'siret' => '41816609600069',
                    'etat_administratif' => 'A',
                    'adresse' => '34 AVENUE DE L OPERA 75002 PARIS',
                    'code_postal' => '75002',
                    'libelle_commune' => 'PARIS 2E ARRONDISSEMENT',
                    'activite_principale' => '62.02A',
                    'latitude' => '48.8692',
                    'longitude' => '2.3331',
                ],
                'matching_etablissements' => [],
            ]],
        ]);

        $company = $service->lookupBySiret('418 166 096 00069');

        self::assertSame('41816609600069', $company->siret);
        self::assertSame('418166096', $company->siren);
        self::assertSame('OCTO-TECHNOLOGY', $company->legalName);
        self::assertSame('Société par actions simplifiée (SAS)', $company->legalForm);
        self::assertSame('62.02A', $company->activityCode);
        self::assertSame('FR16418166096', $company->vatNumber);
        self::assertSame('France', $company->country);
        self::assertSame(48.8692, $company->latitude);
    }

    public function testItRejectsAnInactiveEstablishment(): void
    {
        $service = $this->createService([
            'results' => [[
                'siren' => '418166096',
                'nom_raison_sociale' => 'ENTREPRISE FERMEE',
                'siege' => [
                    'siret' => '41816609600069',
                    'etat_administratif' => 'F',
                ],
            ]],
        ]);

        $this->expectException(InactiveCompanyException::class);
        $service->lookupBySiret('41816609600069');
    }

    public function testItRequiresAnExactSiretMatch(): void
    {
        $service = $this->createService([
            'results' => [[
                'siren' => '418166096',
                'siege' => [
                    'siret' => '41816609600051',
                    'etat_administratif' => 'A',
                ],
                'matching_etablissements' => [],
            ]],
        ]);

        $this->expectException(CompanyNotFoundException::class);
        $service->lookupBySiret('41816609600069');
    }

    public function testItConvertsRemoteFailuresToAUserFacingException(): void
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 503]));
        $service = new CompanyLookupService($client, new NullLogger(), 'https://example.test');

        $this->expectException(CompanyLookupUnavailableException::class);
        $service->lookupBySiret('41816609600069');
    }

    /** @param array<string, mixed> $payload */
    private function createService(array $payload): CompanyLookupService
    {
        $response = new MockResponse((string) json_encode($payload, JSON_THROW_ON_ERROR));

        return new CompanyLookupService(
            new MockHttpClient($response),
            new NullLogger(),
            'https://example.test',
        );
    }
}
