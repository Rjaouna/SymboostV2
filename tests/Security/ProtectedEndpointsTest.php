<?php

namespace App\Tests\Security;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

class ProtectedEndpointsTest extends WebTestCase
{
    public function testLoginPageDoesNotRequireTheLegacyCommercialSession(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#login-form-title', 'Connexion');
        self::assertSelectorExists('img.sb-login-logo[src]');
        self::assertSame('/login', $client->getRequest()->getPathInfo());
    }

    /**
     * @dataProvider protectedEndpointProvider
     */
    public function testSensitiveEndpointsRequireAuthentication(string $method, string $path): void
    {
        $client = static::createClient();
        $client->request($method, $path);

        self::assertTrue(
            in_array($client->getResponse()->getStatusCode(), [302, 401, 403], true),
            sprintf(
                'Expected %s %s to require authentication or authorization, got HTTP %d.',
                $method,
                $path,
                $client->getResponse()->getStatusCode()
            )
        );
    }

    public function testCommandStatisticsRouteIsNotCapturedByClientRoute(): void
    {
        static::createClient();
        $router = static::getContainer()->get(RouterInterface::class);

        self::assertSame(
            'api_commandes_statistics',
            $router->match('/api/commandes/statistiques')['_route']
        );
        self::assertSame(
            'api_cartes_sim_stock_by_type',
            $router->match('/api/cartes-sim/stock-par-type')['_route']
        );
    }

    public function testSimTypeAndNumericCardRoutesAreDistinct(): void
    {
        static::createClient();
        $router = static::getContainer()->get(RouterInterface::class);

        self::assertSame(
            'app_carte_sim_by_type',
            $router->match('/carte/sim/type/sim20')['_route']
        );
        self::assertSame(
            'app_carte_sim_show',
            $router->match('/carte/sim/123')['_route']
        );
    }

    public function testLegacyTypeNameUsesTheCompatibilityRoute(): void
    {
        static::createClient();
        $router = static::getContainer()->get(RouterInterface::class);

        self::assertSame(
            'app_carte_sim_legacy_type',
            $router->match('/carte/sim/im20')['_route']
        );
    }

    public static function protectedEndpointProvider(): iterable
    {
        yield 'users list api' => ['GET', '/api/users'];
        yield 'current reseller quota' => ['GET', '/api/user/quota'];
        yield 'orders api' => ['GET', '/api/commande'];
        yield 'client orders api' => ['GET', '/api/commandes/CLIENT001'];
        yield 'biper api' => ['POST', '/api/biper/CLIENT001'];
        yield 'stock scanner api' => ['POST', '/api/scan-chapelet'];
        yield 'database reset' => ['POST', '/reset-database'];
        yield 'command statistics api' => ['GET', '/api/commandes/statistiques'];
        yield 'SIM stock statistics api' => ['GET', '/api/cartes-sim/stock-par-type'];
        yield 'admin password reset' => ['POST', '/app/utilisateurs/3/reset-password'];
        yield 'SIM type catalog import' => ['POST', '/syma/business/config/1/sim-types/import'];
        yield 'bonus redemption' => ['POST', '/management/bonus/management/redeem'];
        yield 'gift campaign administration' => ['GET', '/admin/cadeaux'];
        yield 'gift campaign creation' => ['POST', '/admin/cadeaux/brouillon'];
        yield 'reseller gift history' => ['GET', '/mes-cadeaux'];
        yield 'gift availability' => ['GET', '/api/cadeaux/disponible'];
        yield 'gift claim' => ['POST', '/api/cadeaux/1/reclamer'];
    }
}
