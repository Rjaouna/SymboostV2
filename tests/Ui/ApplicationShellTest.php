<?php

namespace App\Tests\Ui;

use App\Entity\User;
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
        self::assertSelectorTextContains('nav.sb-sidebar-nav', 'Utilisateurs');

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
