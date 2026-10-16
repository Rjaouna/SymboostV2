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
    public function testAdminShellRendersItsNavigation(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_ADMIN', 'Administration');

        $client->request('GET', '/access-denied');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('aside.sb-sidebar');
        self::assertSelectorExists('.sb-sidebar-brand img.sb-brand-logo[alt="SYM Boost"]');
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Opérations');
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Stock SIM');
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Réseau');
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Revendeurs');
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Commerciaux');
        self::assertSelectorNotExists('nav.sb-sidebar-nav details');

        $client->request('GET', '/access-denied');

        self::assertResponseIsSuccessful();
    }

    public function testResellerShellRendersItsNavigation(): void
    {
        $client = $this->createAuthenticatedClient('ROLE_USER', 'Revendeur');

        $client->request('GET', '/access-denied');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('aside.sb-sidebar');
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Nouvelle commande');
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Mes cartes SIM');
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Mes factures');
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
