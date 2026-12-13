<?php

namespace App\Tests\Ui;

use App\Entity\User;
use App\Repository\CommercialRepository;
use App\Repository\UserRepository;
use App\Service\BannerService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class ApplicationShellTest extends WebTestCase
{
    public function testServerNotificationsPreserveSeverityAndEscapeTheirMessages(): void
    {
        static::bootKernel();
        $html = static::getContainer()->get('twig')->render('partials/_flash_messages.html.twig', ['app' => ['flashes' => [
            'danger' => ['<img src=x onerror=alert(1)>'], 'warning' => ['Vérification requise.'], 'notice' => ['Information.'],
        ]]]);
        $page = new \Symfony\Component\DomCrawler\Crawler($html);
        self::assertCount(3, $page->filter('[data-sb-notification]'));
        self::assertCount(1, $page->filter('[data-level="error"][role="alert"]'));
        self::assertCount(1, $page->filter('[data-level="warning"] [data-feedback-message]'));
        self::assertCount(1, $page->filter('[data-level="info"]'));
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;img', $html);
    }

    public function testAdminShellRendersItsNavigation(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_ADMIN', 'Administration');

        $client->request('GET', '/access-denied');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('aside.sb-sidebar');
        self::assertSelectorExists('body.sb-portal-admin .sb-portal-brand img[alt="SYM Boost"]');
        self::assertSelectorCount(6, '.sb-portal-nav details');
        foreach (['Supervision', 'Opérations', 'Stock SIM', 'Réseau', 'Territoires', 'Configuration'] as $section) {
            self::assertSelectorExists('.sb-portal-nav summary[aria-label="'.$section.'"]');
        }
        self::assertSelectorTextContains('#admin-menu-network', 'Revendeurs');
        self::assertSelectorTextContains('#admin-menu-network', 'Commerciaux');
        self::assertSelectorTextContains('#admin-menu-settings', 'Formats de chapelets');
        self::assertSelectorTextContains('#admin-menu-monitoring', 'Centre de supervision');
        self::assertSelectorTextContains('#admin-menu-settings', 'Réinitialiser les usages mensuels');
        self::assertSelectorExists('#admin-menu-operations a[data-sb-panel]');
        self::assertSelectorCount(6, '#mobileNavigation details');
        self::assertSelectorExists('#confirmModal form[method="POST"] input[name="_token"]');
        self::assertSelectorExists('#confirmModal input[name="password"][required]');
        self::assertSelectorExists('#newUserWithoutCode[data-account-notifications-url-value="/api/users/count/no-code-client"]');

        $client->request('GET', '/access-denied');

        self::assertResponseIsSuccessful();
    }

    public function testResellerShellRendersItsNavigation(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_USER', 'Revendeur');

        $client->request('GET', '/access-denied');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('aside.sb-sidebar');
        self::assertSelectorExists('body.sb-portal aside.sb-portal-rail');
        self::assertSelectorTextContains('nav.sb-portal-nav', 'Nouvelle commande');
        self::assertSelectorTextContains('nav.sb-portal-nav', 'Mes cartes SIM');
        self::assertSelectorTextContains('nav.sb-portal-nav', 'Mes factures');
        self::assertSelectorExists('#mobileNavigation .sb-portal-mobile-link[href="/mes-cadeaux"]');
        self::assertSelectorNotExists('.sb-admin-navigation');
        self::assertSelectorNotExists('#confirmModal');
    }

    public function testCommercialUsesTheRedRailAndKeepsItsOwnNavigation(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_COMMERCIAL', 'Commercial');
        $client->request('GET', '/access-denied');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('aside.sb-sidebar');
        self::assertSelectorExists('.sb-portal-nav a[aria-label="Servir un client"]');
        self::assertSelectorExists('.sb-portal-nav a[aria-label="Mes tournées"]');
        self::assertSelectorNotExists('.sb-portal-nav a[aria-label="Nouvelle commande"]');
        self::assertSelectorNotExists('.sb-admin-navigation');
    }

    public function testCommercialListShowsTourCountsStatusAndCurrentZones(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_ADMIN', 'Administration');
        $users = [];
        foreach (['Asma@Example.test', 'available@example.test', 'unlinked@example.test'] as $index => $email) {
            $user = (new User())->setEmail($email)->setNomResponsable('Commercial '.($index + 1))->setType('Commercial');
            (new \ReflectionProperty(User::class, 'id'))->setValue($user, $index + 1);
            $users[] = $user;
        }

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findBy')->willReturn($users);
        static::getContainer()->set(UserRepository::class, $userRepository);
        $commercialRepository = $this->createMock(CommercialRepository::class);
        $commercialRepository->method('getTourneeMetricsByEmail')->willReturn([
            'asma@example.test' => ['completed' => 12, 'active' => 2, 'total' => 14, 'tours' => [['id' => 42, 'zone' => 'Secteur Nord'], ['id' => 43, 'zone' => 'Secteur Sud']]],
            'available@example.test' => ['completed' => 3, 'active' => 0, 'total' => 3, 'tours' => []],
        ]);
        static::getContainer()->set(CommercialRepository::class, $commercialRepository);

        $client->request('GET', '/app/utilisateurs/commeciaux');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(4, '.sb-commercial-stat');
        self::assertSelectorTextContains('.sb-commercial-stat:nth-child(2)', '1');
        self::assertSelectorTextContains('.sb-commercial-stat:nth-child(3)', '2');
        self::assertSelectorTextContains('.sb-commercial-stat:nth-child(4)', '15');
        self::assertSelectorCount(1, 'tr[data-terrain-status="active"]');
        self::assertSelectorCount(2, 'tr[data-terrain-status="available"]');
        self::assertSelectorExists('td[data-order="12"]');
        self::assertSelectorExists('td[data-order="0"]');
        self::assertSelectorTextContains('.sb-commercial-tours', 'Secteur Nord');
        self::assertSelectorExists('a[href="/tournee/tournee/42"]');
        self::assertSelectorCount(3, '#commercial-status option');
        self::assertSelectorCount(1, '.sb-portal-nav a[aria-current="page"]');
        self::assertSelectorTextContains('.sb-portal-nav a[aria-current="page"]', 'Commerciaux');
        self::assertSelectorExists('.sb-portal-nav summary.is-active[aria-label="Réseau"]');
        self::assertSelectorExists('#mobileNavigation details[open] a.is-active');
    }

    public function testLoginUsesThePublicAuthenticationShell(): void
    {
        $client = static::createClient();

        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.sb-public-auth');
        self::assertSelectorExists('.sb-public-auth-photo');
        self::assertSelectorExists('form.sb-login-form');
        self::assertSelectorExists('#inputEmail');
        self::assertSelectorExists('#inputPassword');
        self::assertSelectorNotExists('aside.sb-sidebar');
        self::assertSelectorNotExists('.sb-portal-rail');
    }

    public function testRegistrationFlowStaysPublicForAnAuthenticatedVisitor(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_ADMIN', 'Administration');

        $client->request('GET', '/register/check-email');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.sb-public-auth');
        self::assertSelectorExists('.sb-public-auth-visual');
        self::assertSelectorNotExists('aside.sb-sidebar');
        self::assertSelectorNotExists('.sb-topbar');
        self::assertSelectorNotExists('.sb-account-notice');
        self::assertSelectorNotExists('.sb-portal-rail');
    }

    private function createAuthenticatedClient(string $role, string $type): KernelBrowser
    {
        $client = static::createClient();
        $client->disableReboot();

        $bannerService = $this->createMock(BannerService::class);
        $bannerService->method('getBanners')->willReturn([]);
        static::getContainer()->set(BannerService::class, $bannerService);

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
        static::getContainer()->set('security.user.provider.concrete.app_user_provider', $userProvider);

        $client->loginUser($user);

        return $client;
    }
}
