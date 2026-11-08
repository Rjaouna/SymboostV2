<?php

namespace App\Tests\Ui;

use App\Entity\{CarteSim, Chapelet, Commande, CommandeItem, Facture, LigneFacture, LignesCommande, Limitation, PendingSimCards, Quota, SimType, SimTypeQuota, SurpriseCampaign, Usage, User, UserSimUsage};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class SimTypeDeletionTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    private SimType $unused;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(false);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->manager->getConnection();
        self::assertSame('pdo_sqlite', $connection->getParams()['driver']);
        self::assertTrue($connection->getParams()['memory'] ?? false);
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        $fixtureManager = SurpriseGiftEnvironment::manager($connection);
        $fixtureManager = new EntityManager($connection, $fixtureManager->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtureManager);
        $this->fixture = AsyncUiEnvironment::seed($fixtureManager);

        $admin = $this->manager->find(User::class, $this->fixture['admin']->getId())->setRoles(['ROLE_ADMIN']);
        $this->unused = (new SimType())->setNom('Carte sans activité commerciale')->setCode('UNUSED')->setPrix('3.00');
        $this->unused->setQuotaLimit($this->manager->find(Quota::class, $this->fixture['quota']->getId()), 20);
        $this->manager->persist($this->unused);
        $this->manager->persist(new UserSimUsage($this->manager->find(User::class, $this->fixture['reseller']->getId()), $this->unused));
        $this->manager->flush();
        $this->browser->loginUser($admin);
    }

    private function deletionForm(): array
    {
        $page = $this->browser->request('GET', '/sim/type');
        self::assertResponseIsSuccessful();
        return $page->filter('form[action="/sim/type/'.$this->unused->getId().'"]')->form()->getPhpValues();
    }

    private function delete(array $values): array
    {
        $this->browser->request('POST', '/sim/type/'.$this->unused->getId(), $values, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        return json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testAdminSeesEnabledAndDisabledActionsInTheListAndEditForm(): void
    {
        $this->deletionForm();
        $usedId = $this->fixture['types'][0]->getId();
        self::assertSelectorExists('form[action="/sim/type/'.$this->unused->getId().'"] button[type="submit"]:not([disabled])');
        self::assertSelectorExists('.sb-disabled-row-action[tabindex="0"][data-bs-title*="chapelets"] button[disabled]');
        self::assertSelectorNotExists('form[action="/sim/type/'.$usedId.'"]');
        $this->browser->request('GET', '/sim/type/'.$usedId.'/edit');
        self::assertSelectorExists('.sb-danger-zone .sb-disabled-row-action button[disabled]');
        $this->browser->request('GET', '/sim/type/'.$this->unused->getId().'/edit');
        self::assertSelectorExists('.sb-danger-zone form button[type="submit"]:not([disabled])');
    }

    public function testUnusedTypeCanBeDeletedWithQuotaSettingsAndEmptyCounters(): void
    {
        $id = $this->unused->getId();
        $result = $this->delete($this->deletionForm());
        self::assertResponseIsSuccessful();
        self::assertTrue($result['success']);
        self::assertNull($this->manager->find(SimType::class, $id));
        self::assertSame(0, $this->manager->getRepository(SimTypeQuota::class)->count(['simType' => $id]));
        self::assertSame(0, $this->manager->getRepository(UserSimUsage::class)->count(['simType' => $id]));
        self::assertNotNull($this->manager->find(Quota::class, $this->fixture['quota']->getId()));
        self::assertNotNull($this->manager->find(User::class, $this->fixture['reseller']->getId()));
        self::assertSame([], $this->manager->getConnection()->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    /** @dataProvider references */
    public function testNewAttachmentsDisableTheIconAndBlockAPreviouslyEnabledRequest(string $reference, string $reason): void
    {
        // The form was valid before another operation attached the type.
        $values = $this->deletionForm();
        $this->attach($reference);
        $this->manager->flush();
        $result = $this->delete($values);
        self::assertResponseStatusCodeSame(409);
        self::assertFalse($result['success']);
        self::assertStringContainsString($reason, $result['message']);
        self::assertNotNull($this->manager->find(SimType::class, $this->unused->getId()));
        self::assertSame(1, $this->manager->getRepository(SimTypeQuota::class)->count(['simType' => $this->unused]));
        self::assertSame(1, $this->manager->getRepository(UserSimUsage::class)->count(['simType' => $this->unused]));
        $this->browser->request('GET', '/sim/type');
        self::assertSelectorExists('button[aria-label="Supprimer '.$this->unused->getNom().'"][disabled]');
        self::assertSelectorNotExists('form[action="/sim/type/'.$this->unused->getId().'"]');
        self::assertSame([], $this->manager->getConnection()->fetchAllAssociative('PRAGMA foreign_key_check'));
    }

    public static function references(): iterable
    {
        yield 'chapelet' => ['chapelet', 'chapelets'];
        yield 'carte SIM' => ['card', 'cartes SIM'];
        yield 'carte en attente' => ['pending', 'cartes SIM en attente'];
        yield 'commande' => ['order', 'commandes'];
        yield 'type secondaire de commande groupée' => ['item', 'commandes'];
        yield 'ligne de commande' => ['line', 'lignes de commande'];
        yield 'campagne même en brouillon' => ['campaign', 'campagnes de cadeaux'];
        yield 'consommation historique' => ['legacy_usage', 'consommations'];
        yield 'consommation positive' => ['usage', 'consommations ou bonus'];
        yield 'consommation négative après bonus' => ['negative_usage', 'consommations ou bonus'];
        yield 'bonus sans consommation' => ['bonus', 'consommations ou bonus'];
        yield 'règle tarifaire' => ['pricing', 'règles tarifaires'];
        yield 'facture conservée seule' => ['invoice', 'factures ou avoirs'];
        yield 'ancien libellé de facture tronqué' => ['truncated_invoice', 'factures ou avoirs'];
        yield 'facture référencée par code' => ['code_invoice', 'factures ou avoirs'];
    }

    private function attach(string $reference): void
    {
        $type = $this->unused;
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $chapelet = $this->manager->getRepository(Chapelet::class)->findOneBy([]);
        $order = $this->manager->getRepository(Commande::class)->findOneBy([]);
        $now = new \DateTimeImmutable();
        if (in_array($reference, ['usage', 'negative_usage', 'bonus'], true)) {
            $usage = $this->manager->getRepository(UserSimUsage::class)->findOneBy(['simType' => $type]);
            if ($reference === 'bonus') { $usage->redeem(1, 100); $usage->setUsed(0); }
            else $usage->setUsed($reference === 'negative_usage' ? -1 : 1);
            return;
        }
        if (str_contains($reference, 'invoice')) {
            $name = match ($reference) { 'truncated_invoice' => mb_substr($type->getNom(), 0, 20), 'code_invoice' => $type->getCode(), default => $type->getNom() };
            $entity = (new LigneFacture())->setFacture($this->manager->getRepository(Facture::class)->findOneBy([]))
                ->setTypeCarteSim($name)->setQuantite(5)->setPrixUnitaireHT(2.5)->setMontantTotalHT(12.5);
        } else {
            $entity = match ($reference) {
                'chapelet' => (new Chapelet())->setCodeChapelet('02GBA999999999')->setTypeCartes($type)->setReserved(false)->setCreatedAt($now)->setUpdatedAt($now),
                'card' => (new CarteSim())->setSerialNumber('8999999999999999991')->setType($type)->setChapelet($chapelet)->setReserved(false),
                'pending' => (new PendingSimCards())->setSerialNumber('8999999999999999992')->setType($type)->setChapelet($chapelet)->setMigrated(false)->setImportedCsv(false),
                'item' => new CommandeItem($order, $type, 5, 300),
                'order' => (new Commande())->setNumero('DELETE-TEST')->setCodeClient($user->getCodeClient())->setUser($user)->setTypeSim($type)->setSimType($type->getNom())
                    ->setQte(5)->setQtevalidee(0)->setTotal('15.00')->setMontantHt(12.5)->setStatus('en_attente')->setCreatedAt($now),
                'line' => (new LignesCommande())->setCommande($order)->setPrixUnitaire('3.00')->setCreatedAt($now)->setTypeSim($type)->setSerialNumber('8999999999999999993')->setNumeroCommande($order->getNumero()),
                'campaign' => (new SurpriseCampaign())->setName('Brouillon attaché')->setSimType($type),
                'legacy_usage' => (new Usage())->setUser($user)->setType($type)->setConsomation(1),
                'pricing' => (new Limitation())->setTypeCarte($type)->setLimite(100)->setPrix(3.00),
            };
        }
        $this->manager->persist($entity);
    }

    public function testForgedCsrfCannotDeleteAnUnusedType(): void
    {
        $result = $this->delete(['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($result['success']);
        self::assertNotNull($this->manager->find(SimType::class, $this->unused->getId()));
    }

    public function testResellersCannotDeleteTypes(): void
    {
        $values = $this->deletionForm();
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->catchExceptions(true);
        $this->browser->request('POST', '/sim/type/'.$this->unused->getId(), $values, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->manager->find(SimType::class, $this->unused->getId()));
    }
}
