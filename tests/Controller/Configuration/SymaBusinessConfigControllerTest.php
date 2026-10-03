<?php

namespace App\Tests\Controller\Configuration;

use App\Controller\Configuration\SymaBusinessConfigController;
use App\Service\BrandLogoUploader;
use App\Service\CompanyLookupService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;

final class SymaBusinessConfigControllerTest extends TestCase
{
    public function testLookupReturnsFieldsReadyForTheBusinessConfigurationForm(): void
    {
        $service = new CompanyLookupService(
            new MockHttpClient(new MockResponse((string) json_encode([
                'results' => [[
                    'siren' => '418166096',
                    'nom_raison_sociale' => 'OCTO-TECHNOLOGY',
                    'nature_juridique' => '5710',
                    'tva' => ['FR16418166096'],
                    'siege' => [
                        'siret' => '41816609600069',
                        'etat_administratif' => 'A',
                        'adresse' => '34 AVENUE DE L OPERA',
                        'code_postal' => '75002',
                        'libelle_commune' => 'PARIS 2E ARRONDISSEMENT',
                        'activite_principale' => '62.02A',
                    ],
                ]],
            ], JSON_THROW_ON_ERROR))),
            new NullLogger(),
            'https://example.test',
        );

        $controller = new SymaBusinessConfigController(new BrandLogoUploader(sys_get_temp_dir()));
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->with('serializer')->willReturn(false);
        $controller->setContainer($container);
        $response = $controller->lookupCompany(Request::create('/?siret=41816609600069'), $service);
        $payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('OCTO-TECHNOLOGY', $payload['company']);
        self::assertSame('418166096', $payload['fields']['numeroDeRegistre']);
        self::assertSame('Société par actions simplifiée (SAS)', $payload['fields']['formeJuridique']);
        self::assertSame('62.02A', $payload['fields']['codeApeNaf']);
        self::assertSame('FR16418166096', $payload['fields']['numeroDeTvaIntracommunautaire']);
        self::assertSame('34 AVENUE DE L OPERA, 75002 PARIS 2E ARRONDISSEMENT, France', $payload['fields']['adresse']);
    }
}
