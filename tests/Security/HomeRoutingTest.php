<?php

namespace App\Tests\Security;

use App\Entity\User;
use App\Entity\SimType;
use App\Repository\BannerRepository;
use App\Repository\FactureRepository;
use App\Repository\UserRepository;
use App\Repository\SimTypeRepository;
use App\Service\BannerService;
use App\Service\Configuration\BusinessConfigChecker;
use App\Service\InvoiceGenerationReadiness;
use App\Service\ProfileCompletionService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class HomeRoutingTest extends WebTestCase
{
    public function testAdminIsSentToConfigurationWhenBusinessConfigurationIsMissing(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_ADMIN', 'Administration');

        $client->request('GET', '/');

        self::assertResponseRedirects('/syma/business/config/new');
    }

    public function testAdminDashboardWiresTheChartsControllerOnce(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_ADMIN', 'Administration', true);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '[data-controller~="dashboard-charts"]');
        self::assertSelectorExists('[data-dashboard-charts-target="ordersCanvas"]');
        self::assertSelectorExists('[data-dashboard-charts-target="quotaCanvas"]');
        self::assertSelectorExists('[data-dashboard-charts-target="salesCanvas"]');
        self::assertSelectorCount(3, '.sb-chart-heading');
        self::assertSelectorTextContains('#quotas-chart-title', 'Stat quotas attribués');
    }

    public function testInvoiceGenerationIsDisabledAndDirectAccessIsBlockedWhenSimTypesAreMissing(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_ADMIN', 'Administration', true);
        $client->disableReboot();

        $missingSimTypes = ['cartesim05' => 'Carte SIM 5'];
        $unavailableReason = 'Créez d’abord les types de cartes manquants : Carte SIM 5 (cartesim05).';
        $readiness = $this->createMock(InvoiceGenerationReadiness::class);
        $readiness->method('getMissingSimTypes')->willReturn($missingSimTypes);
        $readiness->method('getUnavailableReason')->willReturn($unavailableReason);
        static::getContainer()->set(InvoiceGenerationReadiness::class, $readiness);

        $client->request('GET', '/app/factures');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-invoice-generation-disabled][disabled]');
        self::assertSelectorTextContains('[data-invoice-generation-warning]', 'Carte SIM 5');
        self::assertSelectorExists('[data-invoice-generation-warning] a[href="/sim/type"]');

        $client->request('GET', '/generate-invoices-fac');

        self::assertResponseRedirects('/app/factures');
    }

    public function testOpeningNewOrderDisplaysDatabaseSimTypesWithoutSubmittingTheForm(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_USER', 'Revendeur', true);
        $client->disableReboot();

        $simType = $this->createMock(SimType::class);
        $simType->method('getId')->willReturn(42);
        $simType->method('getNom')->willReturn('im 20');
        $simType->method('getCode')->willReturn('sim20');
        $simType->method('getPrix')->willReturn('10');

        $simTypeRepository = $this->createMock(SimTypeRepository::class);
        $simTypeRepository->method('findBy')->willReturn([$simType]);
        static::getContainer()->set(SimTypeRepository::class, $simTypeRepository);

        $client->request('GET', '/user/commande/new');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Nouvelle commande');
        self::assertSelectorTextContains('#simType', 'im 20');
        self::assertSelectorNotExists('.sb-flash-danger');
    }

    public function testResellerDashboardRendersIndicatorsBeforeJavascriptRuns(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_USER', 'Revendeur', true);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '[data-controller~="reseller-dashboard"]');
        self::assertSelectorTextSame('#nombreEnAttente', '0');
        self::assertSelectorTextSame('#nombreEnCours', '0');
        self::assertSelectorTextSame('#nombreValidee', '0');
        self::assertSelectorTextSame('#totalBonus', '0');
        self::assertSelectorTextSame('#totalQuantiteValidee', '0');
    }

    /**
     * @dataProvider operationalRoleProvider
     */
    public function testOperationalRolesCanReachHomeWhenBusinessConfigurationIsMissing(
        string $role,
        string $type,
        string $expectedNavigationLabel,
    ): void {
        $client = $this->createAuthenticatedClient($role, $type);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav.sb-sidebar-nav', $expectedNavigationLabel);
    }

    public static function operationalRoleProvider(): iterable
    {
        yield 'commercial' => ['ROLE_COMMERCIAL', 'Commercial', 'Mes tournées'];
        yield 'reseller' => ['ROLE_USER', 'Revendeur', 'Nouvelle commande'];
    }

    private function createAuthenticatedClient(string $role, string $type, bool $configurationComplete = false): KernelBrowser
    {
        $client = static::createClient();
        $container = static::getContainer();

        $configChecker = $this->createMock(BusinessConfigChecker::class);
        $configChecker->method('isConfigComplete')->willReturn($configurationComplete);
        $container->set(BusinessConfigChecker::class, $configChecker);

        $profileCompletionService = $this->createMock(ProfileCompletionService::class);
        $profileCompletionService->method('checkProfileCompleteness')->willReturn([]);
        $container->set(ProfileCompletionService::class, $profileCompletionService);

        $bannerService = $this->createMock(BannerService::class);
        $bannerService->method('getBanners')->willReturn([]);
        $container->set(BannerService::class, $bannerService);

        $factureRepository = $this->createMock(FactureRepository::class);
        $factureRepository->method('findBy')->willReturn([]);
        $container->set(FactureRepository::class, $factureRepository);

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findAllWithCoordinates')->willReturn([]);
        $container->set(UserRepository::class, $userRepository);

        $bannerRepository = $this->createMock(BannerRepository::class);
        $container->set(BannerRepository::class, $bannerRepository);

        $user = (new User())
            ->setEmail(strtolower($type).'@example.test')
            ->setNomResponsable('Compte '.$type)
            ->setNomSociete('Entreprise de démonstration')
            ->setCodeClient('C12345678')
            ->setType($type)
            ->setRoles([$role]);

        $userProvider = $this->createMock(UserProviderInterface::class);
        $userProvider->method('refreshUser')->willReturn($user);
        $userProvider->method('supportsClass')->willReturn(true);
        $userProvider->method('loadUserByIdentifier')->willReturn($user);
        $container->set('security.user.provider.concrete.app_user_provider', $userProvider);

        $client->loginUser($user);

        return $client;
    }
}
