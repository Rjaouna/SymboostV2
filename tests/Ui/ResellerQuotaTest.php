<?php

namespace App\Tests\Ui;

use App\Entity\Quota;
use App\Entity\User;
use App\Tests\Support\AsyncUiEnvironment;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\Common\EventManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ResellerQuotaTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame('pdo_sqlite', $this->manager->getConnection()->getParams()['driver']);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $fixtureManager = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $fixtureManager = new EntityManager($this->manager->getConnection(), $fixtureManager->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtureManager);
        $this->fixture = AsyncUiEnvironment::seed($fixtureManager);
        $this->fixture['reseller']->setSim5Usage(0)->setSim10Usage(0)->setSim15Usage(0)->setSim20Usage(0);
        foreach ($this->fixture['reseller']->getSimUsages() as $usage) $usage->setUsed(0);
        $fixtureManager->flush();
        $this->browser->loginUser($this->fixture['reseller']);
    }

    public function testBadgeRendersBeforeJavascriptOnAllResellerPagesAndInOrderDialog(): void
    {
        foreach (['/access-denied', '/client/profile', '/mes-cadeaux'] as $path) {
            $this->browser->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('body.sb-portal-reseller[data-reseller-quota-url-value="/api/user/quota"]');
            self::assertSelectorTextContains('.sb-portal-tools .sb-quota', 'Quota démonstration');
            self::assertSelectorTextContains('.sb-portal-tools .sb-quota-balance', '400');
            self::assertSelectorTextContains('#sb-entity-dialog .sb-quota', 'Quota démonstration');
            self::assertSelectorCount(2, '.sb-quota');
            self::assertSelectorCount(2, 'button.sb-quota[aria-haspopup="dialog"][aria-controls="sb-quota-dialog"]');
            self::assertSelectorCount(1, 'dialog#sb-quota-dialog[aria-labelledby="sb-quota-dialog-title"]');
            self::assertSelectorNotExists('#sb-quota-dialog[data-turbo-temporary]');
            self::assertSelectorCount(4, '#sb-quota-dialog .sb-quota-cards > .sb-quota-card');
            self::assertSelectorCount(4, '#sb-quota-dialog .sb-quota-cards img[src*="/img/sim-types/sim-"]');
            self::assertSelectorTextContains('#sb-quota-dialog .sb-quota-overview', '400');
            self::assertSelectorNotExists('.sb-quota-popover');
            self::assertSelectorNotExists('.sb-quota-sync');
        }
    }

    public function testEndpointReturnsOnlyCurrentUsersQuotaAndDoesNotCacheIt(): void
    {
        $this->browser->request('GET', '/api/user/quota?user='.$this->fixture['admin']->getId());
        self::assertResponseIsSuccessful();
        $data = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['assigned', 'name', 'discountPercentage', 'state', 'totalRemaining', 'totalSimRemaining', 'rows'], array_keys($data));
        self::assertSame('Quota démonstration', $data['name']);
        self::assertSame(400, $data['totalRemaining']);
        $first = array_values(array_filter($data['rows'], fn ($row) => $row['id'] === $this->fixture['types'][0]->getId()))[0];
        self::assertSame([100, 0, 100], [$first['limit'], $first['used'], $first['remaining']]);
        self::assertStringContainsString('no-store', $this->browser->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('private', $this->browser->getResponse()->headers->get('Cache-Control'));
    }

    public function testLaterRequestsReflectAssignmentLimitsAndConsumptionChangedElsewhere(): void
    {
        $this->browser->request('GET', '/api/user/quota');
        $this->manager->getConnection()->update('quota', ['nom' => 'Premium'], ['id' => $this->fixture['quota']->getId()]);
        $this->manager->getConnection()->update('sim_type_quota', ['chapelets' => 30], ['quota_id' => $this->fixture['quota']->getId(), 'sim_type_id' => $this->fixture['types'][0]->getId()]);
        $this->manager->getConnection()->update('user_sim_usage', ['used' => 8], ['user_id' => $this->fixture['reseller']->getId(), 'sim_type_id' => $this->fixture['types'][0]->getId()]);
        $this->manager->clear();
        $this->browser->request('GET', '/api/user/quota');
        self::assertResponseIsSuccessful();
        $data = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertSame('Premium', $data['name']);
        self::assertSame(322, $data['totalRemaining']);
        $first = array_values(array_filter($data['rows'], fn ($row) => $row['id'] === $this->fixture['types'][0]->getId()))[0];
        self::assertSame([30, 8, 22], [$first['limit'], $first['used'], $first['remaining']]);

        $this->manager->createQuery('UPDATE '.User::class.' u SET u.quotas = NULL WHERE u.id = :id')
            ->setParameter('id', $this->fixture['reseller']->getId())->execute();
        $this->manager->clear();
        $this->browser->request('GET', '/api/user/quota');
        $data = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertFalse($data['assigned']);
        self::assertSame('unassigned', $data['state']);
        self::assertSame(0, $data['totalRemaining']);
    }

    public function testExhaustedQuotaNeverReturnsNegativeAvailability(): void
    {
        $this->manager->getConnection()->update('user_sim_usage', ['used' => 105], ['user_id' => $this->fixture['reseller']->getId()]);
        $this->manager->clear();
        $this->browser->request('GET', '/api/user/quota');
        self::assertResponseIsSuccessful();
        $data = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertTrue($data['assigned']);
        self::assertSame('exhausted', $data['state']);
        self::assertSame(0, $data['totalRemaining']);
        self::assertSame(0, $data['rows'][0]['remaining']);
    }

    public function testOtherRolesHaveNeitherTheBadgeNorAccessToTheResellerEndpoint(): void
    {
        foreach (['admin-ajax@example.test', 'commercial-ajax@example.test'] as $email) {
            $this->browser->loginUser($this->manager->getRepository(User::class)->findOneBy(['email' => $email]));
            $this->browser->request('GET', '/access-denied');
            self::assertSelectorNotExists('.sb-quota');
            self::assertSelectorNotExists('#sb-quota-dialog');
            self::assertSelectorNotExists('body[data-controller="reseller-quota"]');
            $this->browser->request('GET', '/api/user/quota');
            self::assertResponseStatusCodeSame(403);
        }
    }
}
