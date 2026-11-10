<?php

namespace App\Tests\Ui;

use App\Entity\{Chapelet, ChapeletCodeFormat, SimType};
use App\Service\{CarteSimImportService, OrderPreparationService, SimTypeFormatAssignment};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class SimTypeOperatorFormatTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    private ChapeletCodeFormat $syma;
    private ChapeletCodeFormat $sfr;
    private ChapeletCodeFormat $inactive;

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
        $fixtures = SurpriseGiftEnvironment::manager($connection);
        $fixtures = new EntityManager($connection, $fixtures->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtures);
        $this->fixture = AsyncUiEnvironment::seed($fixtures);
        $this->syma = $this->manager->getRepository(ChapeletCodeFormat::class)->findOneBy([])->setNom('Syma');
        $this->sfr = (new ChapeletCodeFormat())->setNom('SFR')->setPrefixe('SFR')->setNombreChiffres(13);
        $this->inactive = (new ChapeletCodeFormat())->setNom('Ancien opérateur')->setPrefixe('OLD')->setNombreChiffres(11)->setActif(false);
        $this->manager->persist($this->sfr);
        $this->manager->persist($this->inactive);
        $this->manager->flush();
        $this->browser->loginUser($this->fixture['admin']);
    }

    private function newType(string $format): array
    {
        $page = $this->browser->request('GET', '/sim/type/new');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['sim_type'] = array_replace($values['sim_type'], ['nom' => 'Découverte', 'operator' => $format, 'prix' => '3.00', 'cardsPerBundle' => '10']);
        return $values;
    }

    private function type(): SimType { return $this->manager->find(SimType::class, $this->fixture['types'][0]->getId()); }
    private function csrf(string $id): string
    {
        $this->browser->request('GET', '/configuration/formats-chapelets');
        $request = $this->browser->getRequest();
        $stack = static::getContainer()->get('request_stack');
        $stack->push($request);
        try {
            $token = (string) static::getContainer()->get('security.csrf.token_manager')->getToken($id);
            $request->getSession()->save();
            return $token;
        } finally { $stack->pop(); }
    }

    public function testSelectorUsesActiveFormatIdsAndRenamingUpdatesLinkedOperator(): void
    {
        $values = $this->newType((string) $this->sfr->getId());
        self::assertSelectorExists('select#sim_type_operator[required]');
        self::assertSelectorTextContains('#sim_type_operator', 'Syma');
        self::assertSelectorTextContains('#sim_type_operator', 'SFR');
        self::assertSelectorNotExists('#sim_type_operator option[value="'.$this->inactive->getId().'"]');
        $this->browser->request('POST', '/sim/type/new', $values);
        self::assertResponseRedirects('/sim/type', 303);
        $type = $this->manager->getRepository(SimType::class)->findOneBy(['nom' => 'Découverte']);
        self::assertSame($this->sfr->getId(), $type->getChapeletCodeFormat()->getId());
        self::assertSame(10, $type->getCardsPerBundle());
        $page = $this->browser->request('GET', '/configuration/formats-chapelets/'.$this->sfr->getId().'/edit');
        $form = $page->filter('#main-content form')->form();
        $values = $form->getPhpValues();
        $root = array_key_first($values);
        $values[$root]['nom'] = 'SFR Business';
        $this->browser->request('POST', '/configuration/formats-chapelets/'.$this->sfr->getId().'/edit', $values, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        $this->browser->request('GET', '/sim/type');
        self::assertSelectorTextContains('#main-content', 'SFR Business');
        self::assertSame('SFR Business', $this->manager->find(SimType::class, $type->getId())->getOperator());
    }

    /** @dataProvider invalidSelections */
    public function testInvalidSelectionsCannotCreateAType(string $selection): void
    {
        if ($selection === 'inactive') $selection = (string) $this->inactive->getId();
        $values = $this->newType($selection);
        $this->browser->request('POST', '/sim/type/new', $values);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#sim_type_operator.is-invalid');
        self::assertSame(4, $this->manager->getRepository(SimType::class)->count([]));
    }

    public static function invalidSelections(): iterable
    {
        yield 'required selection' => [''];
        yield 'free text rejected' => ['SFR'];
        yield 'unknown id' => ['999999'];
        yield 'inactive format' => ['inactive'];
    }

    public function testInactiveCurrentFormatIsPreservedAndCanStillBeRenamedOnItsType(): void
    {
        $type = $this->manager->find(SimType::class, $this->fixture['types'][1]->getId())->setChapeletCodeFormat($this->inactive);
        $this->manager->flush();
        $path = '/sim/type/'.$type->getId().'/edit';
        $page = $this->browser->request('GET', $path);
        self::assertSelectorTextContains('#sim_type_operator option[selected]', 'Ancien opérateur (inactif)');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['sim_type']['nom'] = 'Type renommé';
        $this->browser->request('POST', $path, $values);
        self::assertResponseRedirects('/sim/type', 303);
        self::assertSame($this->inactive->getId(), $type->getChapeletCodeFormat()->getId());
    }

    public function testLegacyStockCannotBeLinkedToAnotherOperatorAndInvalidEditsDoNotPersist(): void
    {
        $type = $this->type();
        $originalPrice = $type->getPrix();
        $path = '/sim/type/'.$type->getId().'/edit';
        $page = $this->browser->request('GET', $path);
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['sim_type']['operator'] = (string) $this->sfr->getId();
        $values['sim_type']['prix'] = '123.00';
        $this->browser->request('POST', $path, $values);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#main-content', 'Les chapelets existants ne correspondent pas');
        self::assertNull($type->getChapeletCodeFormat());
        self::assertSame($originalPrice, $this->manager->getConnection()->fetchOne('SELECT prix FROM sim_type WHERE id = ?', [$type->getId()]));
        $values['sim_type']['operator'] = (string) $this->syma->getId();
        $this->browser->request('POST', $path, $values);
        self::assertResponseRedirects('/sim/type', 303);
        self::assertSame($this->syma->getId(), $this->manager->find(SimType::class, $type->getId())->getChapeletCodeFormat()->getId());
        $page = $this->browser->request('GET', $path);
        self::assertSelectorExists('#sim_type_operator[disabled]');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['sim_type']['operator'] = (string) $this->sfr->getId();
        $this->browser->request('POST', $path, $values);
        self::assertResponseRedirects('/sim/type', 303);
        self::assertSame($this->syma->getId(), $this->manager->find(SimType::class, $type->getId())->getChapeletCodeFormat()->getId());
    }

    public function testLinkedFormatDeletionIsDisabledAndRefusedByServerEvenWithoutStock(): void
    {
        $type = $this->manager->find(SimType::class, $this->fixture['types'][1]->getId())->setChapeletCodeFormat($this->sfr);
        $this->manager->flush();
        $this->browser->request('GET', '/configuration/formats-chapelets');
        self::assertSelectorExists('[data-format-id="'.$this->sfr->getId().'"] button[disabled]');
        $this->browser->request('POST', '/configuration/formats-chapelets/'.$this->sfr->getId(), ['_token' => $this->csrf('delete_chapelet_code_format_'.$this->sfr->getId())], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('lié à un type', json_decode($this->browser->getResponse()->getContent(), true)['message']);
        self::assertSame($this->sfr->getId(), $type->getChapeletCodeFormat()->getId());
    }

    public function testUnusedFormatDeletionReturnsJsonAndExistingStockProtectsItsFormat(): void
    {
        foreach ([[$this->syma, 409], [$this->inactive, 200]] as [$format, $status]) {
            $id = $format->getId();
            $this->browser->request('POST', '/configuration/formats-chapelets/'.$id, ['_token' => $this->csrf('delete_chapelet_code_format_'.$id)], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
            self::assertResponseStatusCodeSame($status);
            self::assertSame($status === 200, json_decode($this->browser->getResponse()->getContent(), true)['success']);
        }
    }

    public function testMismatchedScanAndCsvAreRejectedWithoutCreatingStock(): void
    {
        $type = $this->type()->setChapeletCodeFormat($this->syma);
        $this->manager->flush();
        $page = $this->browser->request('GET', '/scan-chapelet');
        $token = $page->filter('[data-stock-scanner-token-value]')->attr('data-stock-scanner-token-value');
        $this->browser->jsonRequest('POST', '/api/scan-chapelet', ['codeChapelet' => 'SFR1234567890123', 'typeCarteId' => $type->getId()], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString('Syma', $this->browser->getResponse()->getContent());
        self::assertSame(3, $this->manager->getRepository(Chapelet::class)->count([]));
    }

    public function testCsvOperatorMismatchLeavesPreproductionUntouched(): void
    {
        $this->type()->setChapeletCodeFormat($this->syma);
        $this->manager->flush();
        $file = tempnam(sys_get_temp_dir(), 'sb-format-');
        try {
            file_put_contents($file, "serialNumber;codeChapelet\n8988000000000000901;SFR1234567890123\n");
            $result = static::getContainer()->get(CarteSimImportService::class)->importFromCsvWithSimType($file, $this->type());
            self::assertSame(0, $result->importedCards);
            self::assertStringContainsString('Syma', implode(' ', $result->errors));
            self::assertSame(0, $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM pending_sim_cards'));
        } finally { unlink($file); }
    }

    public function testDeactivatingFormatStopsNewStockButPreservesDeliveryOfExistingBundles(): void
    {
        $type = $this->type()->setChapeletCodeFormat($this->syma);
        $this->syma->setActif(false);
        $this->manager->flush();
        $bundle = $this->manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => '02GBA000000001']);
        $delivery = static::getContainer()->get(OrderPreparationService::class)->scanChapelet($this->fixture['reseller']->getCodeClient(), $bundle, 'Admin test');
        self::assertCount(5, $delivery['cards']);
        self::assertTrue($bundle->isReserved());
        self::assertSame('Syma', $type->getOperator());
    }

    public function testStaleFormCannotSelectAFormatDeactivatedBeforeSaving(): void
    {
        $type = $this->manager->find(SimType::class, $this->fixture['types'][1]->getId());
        $this->sfr->setActif(false);
        $this->manager->flush();
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('vient d’être désactivé');
        $this->manager->wrapInTransaction(fn () => static::getContainer()->get(SimTypeFormatAssignment::class)->assign($type, $this->sfr));
    }
}
