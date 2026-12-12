<?php

namespace App\Tests\Ui;

use App\Entity\Facture;
use App\Entity\Limitation;
use App\Entity\User;
use App\Entity\Banner;
use App\Entity\Commande;
use App\Entity\SimType;
use App\Tests\Support\AsyncUiEnvironment;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\Common\EventManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AsyncWorkspaceTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(false);
        static::getContainer()->set(\App\Service\StripeCheckoutGateway::class, new \App\Tests\Support\StripeTestGateway(true));
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        // Fail closed if a developer accidentally supplies a real database URL.
        self::assertSame('pdo_sqlite', $this->manager->getConnection()->getParams()['driver']);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $fixtureManager = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $fixtureManager = new EntityManager($this->manager->getConnection(), $fixtureManager->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtureManager);
        $this->fixture = AsyncUiEnvironment::seed($fixtureManager);
        $this->browser->loginUser($this->fixture['admin']);
    }

    public function testListsExposePanelLinksAndSharedAccessibleDialogs(): void
    {
        foreach (['/app/utilisateurs/revendeurs' => 'network', '/quota' => 'settings', '/limitation' => 'settings', '/sim/type' => 'stock', '/zone/' => 'territories', '/commande' => 'operations'] as $url => $section) {
            $this->browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('#main-content a[data-sb-panel]');
            self::assertSelectorExists('dialog#sb-entity-dialog[aria-labelledby]');
            self::assertSelectorExists('dialog#sb-confirm-dialog[aria-describedby]');
            self::assertSelectorExists('#sb-confirm-dialog form[method="dialog"]');
            self::assertSelectorCount(1, '.sb-portal-nav a[aria-current="page"]');
            self::assertSelectorExists('.sb-portal-nav details[data-section="'.$section.'"] summary.is-active');
            self::assertSelectorExists('#admin-menu-'.$section.' a[aria-current="page"]');
        }
    }

    public function testHtmlEnhancementPreservesTheNormalZoneFormAndCsrfValidation(): void
    {
        $crawler = $this->browser->request('GET', '/zone/new', [], [], ['HTTP_X_SB_ASYNC' => '1', 'HTTP_ACCEPT' => 'text/html']);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('#main-content form')->form([
            'zone[nom]' => 'Créée par le test AJAX',
            'zone[description]' => 'Formulaire Symfony et jeton conservés.',
        ]);
        $this->browser->submit($form);
        self::assertResponseRedirects('/zone/', 303);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('#main-content', 'Créée par le test AJAX');
        self::assertSelectorExists('[data-sb-refresh-region="zone-index"]');
    }

    public function testAnInvalidPasswordFormReturnsHtmlErrorsWithoutChangingThePassword(): void
    {
        $user = $this->fixture['admin'];
        $hash = $user->getPassword();
        $crawler = $this->browser->request('GET', '/client/profile');
        $form = $crawler->filter('form[action="/client/profile/password"]')->form([
            'profile_password_form[currentPassword]' => 'Incorrect-current-password',
            'profile_password_form[plainPassword][first]' => 'Another-test-password-2026!',
            'profile_password_form[plainPassword][second]' => 'Another-test-password-2026!',
        ]);
        $this->browser->submit($form, [], ['HTTP_X_SB_ASYNC' => '1', 'HTTP_ACCEPT' => 'text/html']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#main-content .is-invalid');
        self::assertSame($hash, $this->manager->find(User::class, $user->getId())->getPassword());
    }

    public function testProfilePasswordChangePersistsTheNewPasswordAndKeepsTheSession(): void
    {
        $client = new \Symfony\Component\HttpClient\MockHttpClient(new \Symfony\Component\HttpClient\Response\MockResponse(''));
        $this->enablePasswordCheck($client);
        $id = $this->fixture['admin']->getId();
        $crawler = $this->browser->request('GET', '/client/profile');
        $form = $crawler->filter('form[action="/client/profile/password"]')->form([
            'profile_password_form[currentPassword]' => 'Ajax-test-local-2026!',
            'profile_password_form[plainPassword][first]' => 'Profile-change-9V!2026',
            'profile_password_form[plainPassword][second]' => 'Profile-change-9V!2026',
        ]);

        $this->browser->submit($form, [], ['HTTP_X_SB_ASYNC' => '1', 'HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/client/profile');
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sb-flash-success', 'mis à jour');
        $user = $this->manager->find(User::class, $id);
        self::assertTrue(static::getContainer()->get(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class)->isPasswordValid($user, 'Profile-change-9V!2026'));
        self::assertSame(1, $client->getRequestsCount());
    }

    public function testProfilePasswordSecurityServiceFailureReturnsAFieldErrorWithoutChangingTheHash(): void
    {
        $unavailableClient = new \Symfony\Component\HttpClient\MockHttpClient(static function (): never {
            throw new \Symfony\Component\HttpClient\Exception\TransportException('Simulated unavailable password-check service');
        });
        $this->enablePasswordCheck($unavailableClient);
        $id = $this->fixture['admin']->getId();
        $originalHash = $this->fixture['admin']->getPassword();
        $crawler = $this->browser->request('GET', '/client/profile');
        $form = $crawler->filter('form[action="/client/profile/password"]')->form([
            'profile_password_form[currentPassword]' => 'Ajax-test-local-2026!',
            'profile_password_form[plainPassword][first]' => 'Profile-change-9V!2026',
            'profile_password_form[plainPassword][second]' => 'Profile-change-9V!2026',
        ]);

        $this->browser->submit($form, [], ['HTTP_X_SB_ASYNC' => '1', 'HTTP_ACCEPT' => 'text/html']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#main-content', 'vérification');
        self::assertSelectorExists('#profile_password_form_plainPassword_first.is-invalid');
        self::assertSame($originalHash, $this->manager->find(User::class, $id)->getPassword());
    }

    public function testResellerCanChooseASimplePasswordFromTheProfile(): void
    {
        $this->enablePasswordCheck(new \Symfony\Component\HttpClient\MockHttpClient(new \Symfony\Component\HttpClient\Response\MockResponse('')));
        $this->browser->loginUser($this->fixture['reseller']);
        $page = $this->browser->request('GET', '/client/profile');
        self::assertSelectorTextContains('#profile_password_form_plainPassword_first_help', 'Aucun symbole');
        $this->browser->submit($page->filter('form[action="/client/profile/password"]')->form([
            'profile_password_form[currentPassword]' => 'Ajax-test-local-2026!',
            'profile_password_form[plainPassword][first]' => 'Rido26',
            'profile_password_form[plainPassword][second]' => 'Rido26',
        ]));
        self::assertResponseRedirects('/client/profile');
        $this->manager->clear();
        $target = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        self::assertTrue(static::getContainer()->get(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class)->isPasswordValid($target, 'Rido26'));
    }

    public function testActivationLinkUsesTheResellerPolicyAndConsumesItsToken(): void
    {
        $this->enablePasswordCheck(new \Symfony\Component\HttpClient\MockHttpClient(new \Symfony\Component\HttpClient\Response\MockResponse('')));
        $targetId = $this->fixture['reseller']->getId();
        $this->manager->find(User::class, $targetId)->setMustChangePassword(true);
        $this->manager->flush();
        $helper = $this->createMock(\SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface::class);
        $helper->method('validateTokenAndFetchUser')->with('offline-client-token')->willReturnCallback(fn () => $this->manager->find(User::class, $targetId));
        $helper->expects(self::once())->method('removeResetRequest')->with('offline-client-token');
        static::getContainer()->set(\SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface::class, $helper);
        $this->browser->request('GET', '/reset-password/reset/offline-client-token');
        $page = $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#change_password_form_plainPassword_first_help', 'Aucun symbole');
        $this->browser->submit($page->filter('form[name="change_password_form"]')->form([
            'change_password_form[plainPassword][first]' => 'Rido26',
            'change_password_form[plainPassword][second]' => 'Rido26',
        ]));
        self::assertResponseRedirects('/login');
        $this->manager->clear();
        $target = $this->manager->find(User::class, $targetId);
        self::assertFalse($target->mustChangePassword());
        self::assertTrue(static::getContainer()->get(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class)->isPasswordValid($target, 'Rido26'));
    }

    private function enablePasswordCheck(\Symfony\Contracts\HttpClient\HttpClientInterface $client): void
    {
        static::getContainer()->set(\App\Validator\NotCompromisedPasswordValidator::class, new \App\Validator\NotCompromisedPasswordValidator(
            new \Symfony\Component\Validator\Constraints\NotCompromisedPasswordValidator($client, 'UTF-8', true),
            new \Psr\Log\NullLogger(),
        ));
    }

    /** @dataProvider resettableAccounts */
    public function testAdminPasswordResetReturnsAnHtmlConfirmationAndChangesOnlyTheTargetAccount(string $email, string $newPassword): void
    {
        $target = $this->manager->getRepository(User::class)->findOneBy(['email' => $email]);
        $adminHash = $this->fixture['admin']->getPassword();
        $editUrl = '/app/utilisateurs/'.$target->getId().'/edit';
        $crawler = $this->browser->request('GET', $editUrl);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('#sb-password-reset form')->form([
            'change_password_form[plainPassword][first]' => $newPassword,
            'change_password_form[plainPassword][second]' => $newPassword,
        ]);

        $this->browser->submit($form, [], ['HTTP_X_SB_ASYNC' => '1', 'HTTP_ACCEPT' => 'text/html']);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#sb-password-reset form');
        self::assertSelectorExists('#sb-password-reset[data-sb-mutation-success]');
        self::assertSelectorTextContains('#sb-password-reset [data-sb-form-feedback][role="status"]', 'réinitialisé');
        self::assertSelectorExists('#sb-password-reset [data-action="password-tools#generate"]');
        self::assertSelectorExists('#sb-password-reset [aria-label="Copier le mot de passe"]');
        self::assertStringNotContainsString($newPassword, $this->browser->getResponse()->getContent());
        self::assertStringContainsString('no-store', $this->browser->getResponse()->headers->get('Cache-Control'));
        $target = $this->manager->find(User::class, $target->getId());
        self::assertTrue(static::getContainer()->get(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class)->isPasswordValid($target, $newPassword));
        self::assertSame($adminHash, $this->manager->find(User::class, $this->fixture['admin']->getId())->getPassword());
    }

    public function resettableAccounts(): array
    {
        return [['client-ajax@example.test', 'Rido26'], ['commercial-ajax@example.test', 'Isolated-reset-9V!2026']];
    }

    public function testAdminPasswordResetWithoutJavascriptReturnsToItsBlockAndShowsTheLocalResult(): void
    {
        $editUrl = '/app/utilisateurs/'.$this->fixture['reseller']->getId().'/edit';
        $page = $this->browser->request('GET', $editUrl);
        $this->browser->submit($page->filter('#sb-password-reset form')->form([
            'change_password_form[plainPassword][first]' => 'Isolated-reset-9V!2026',
            'change_password_form[plainPassword][second]' => 'Isolated-reset-9V!2026',
        ]));
        self::assertResponseRedirects($editUrl.'#sb-password-reset', 303);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('#sb-password-reset [data-sb-form-feedback]', 'réinitialisé');
        self::assertSelectorNotExists('#sb-password-reset [data-sb-form-feedback][hidden]');
    }

    public function testAdminPasswordResetRejectsInvalidValuesAndCsrfWithoutChangingThePassword(): void
    {
        $targetId = $this->fixture['reseller']->getId();
        $originalHash = $this->fixture['reseller']->getPassword();
        foreach (['short', 'mismatch', 'csrf'] as $invalidCase) {
            $crawler = $this->browser->request('GET', '/app/utilisateurs/'.$targetId.'/edit');
            $form = $crawler->filter('#sb-password-reset form')->form([
                'change_password_form[plainPassword][first]' => $invalidCase === 'short' ? 'short' : 'Isolated-reset-9V!2026',
                'change_password_form[plainPassword][second]' => $invalidCase === 'mismatch' ? 'Different-reset-3W!2026' : ($invalidCase === 'short' ? 'short' : 'Isolated-reset-9V!2026'),
            ]);
            if ($invalidCase === 'csrf') $form['change_password_form[_token]'] = 'invalid-token';

            $this->browser->submit($form, [], ['HTTP_X_SB_ASYNC' => '1', 'HTTP_ACCEPT' => 'text/html']);

            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('#sb-password-reset [data-sb-form-feedback][role="alert"]', 'n’a pas été effectuée');
            self::assertSelectorExists('#sb-password-reset .is-invalid, #sb-password-reset .invalid-feedback, #sb-password-reset .alert-danger');
            self::assertSame($originalHash, $this->manager->find(User::class, $targetId)->getPassword());
        }
    }

    public function testAdminPasswordCheckFailureHasALocalErrorAndDoesNotChangeThePassword(): void
    {
        $this->enablePasswordCheck(new \Symfony\Component\HttpClient\MockHttpClient(static function (): never {
            throw new \Symfony\Component\HttpClient\Exception\TransportException('Simulated password-check outage');
        }));
        $target = $this->fixture['reseller'];
        $originalHash = $target->getPassword();
        $page = $this->browser->request('GET', '/app/utilisateurs/'.$target->getId().'/edit');
        $this->browser->submit($page->filter('#sb-password-reset form')->form([
            'change_password_form[plainPassword][first]' => 'Isolated-reset-9V!2026',
            'change_password_form[plainPassword][second]' => 'Isolated-reset-9V!2026',
        ]), [], ['HTTP_X_SB_ASYNC' => '1', 'HTTP_ACCEPT' => 'text/html']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#sb-password-reset [data-sb-form-feedback]', 'n’a pas été effectuée');
        self::assertSelectorTextContains('#sb-password-reset', 'vérification');
        self::assertSame($originalHash, $this->manager->find(User::class, $target->getId())->getPassword());
    }

    public function testResellerOrderCreationKeepsCsrfQuotaAndHtmlFallback(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $data = $this->orderConfirmation();
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
        $this->browser->request('POST', '/user/commande/new', $data, [], ['HTTP_X_SB_ASYNC' => '1', 'HTTP_ACCEPT' => 'text/html']);
        self::assertResponseRedirects('/', 303);
        $orders = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Commande::class)->findAll();
        self::assertCount(3, $orders);
        $created = $orders[2];
        self::assertSame(5, $created->getQte());
        self::assertSame('en_attente', $created->getStatus());
        $this->browser->request('GET', '/user/commande');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-frame#reseller-orders[data-turbo-action="advance"]');
        self::assertSelectorExists('a[data-sb-panel]');
    }

    public function testOrderWizardRepeatedConfirmationCreatesOneOrderAndConsumesQuotaOnce(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $data = $this->orderConfirmation(2);
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $before = $user->usageFor($this->fixture['types'][0])->getUsed();
        $headers = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json'];
        $this->browser->request('POST', '/user/commande/new', $data, [], $headers);
        self::assertResponseIsSuccessful();
        $first = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($first['success']);
        $this->browser->request('POST', '/user/commande/new', $data, [], $headers);
        self::assertResponseIsSuccessful();
        $second = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($first['orderNumber'], $second['orderNumber']);
        self::assertCount(3, $this->manager->getRepository(Commande::class)->findAll());
        $savedUser = static::getContainer()->get(EntityManagerInterface::class)->find(User::class, $user->getId());
        self::assertSame($before + 2, $savedUser->usageFor($this->fixture['types'][0])->getUsed());
    }

    public function testOrderWizardRequiresCsrfConfirmationAndAValidDraft(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $data = $this->orderConfirmation();
        foreach ([['_token' => 'invalid', 'status' => 403], ['confirmed' => '0', 'status' => 422], ['_draft' => 'invalid', 'status' => 409]] as $change) {
            $status = $change['status']; unset($change['status']);
            $this->browser->request('POST', '/user/commande/new', array_replace($data, $change), [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
            self::assertResponseStatusCodeSame($status);
            self::assertFalse(json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['success']);
        }
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }

    public function testOrderWizardRechecksQuotaAfterTheRecap(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $data = $this->orderConfirmation();
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $user->usageFor($this->fixture['types'][0])->setUsed(100);
        $this->manager->flush();
        $this->browser->request('POST', '/user/commande/new', $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(422);
        $error = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertStringContainsString('quota', mb_strtolower($error['message']));
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }

    public function testOrderWizardInvalidStepSelectionReturnsToTheRelevantForm(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->request('GET', '/user/commande/new', ['step' => 3, 'simType' => $this->fixture['types'][0]->getId(), 'quantity' => 99999]);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#order-step[data-step="1"] input[data-order-quantity]');
        self::assertSelectorTextContains('[data-order-form-target="feedback"]', 'nombre entier');
        $this->browser->request('GET', '/user/commande/new', ['step' => 3, 'simType' => 99999, 'quantity' => 1]);
        self::assertSelectorExists('#order-step[data-step="1"] input[data-order-quantity]');
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }

    public function testCombinedCartShowsEstimatesAndPreservesQuantitiesWhenEditing(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $crawler = $this->browser->request('GET', '/user/commande/new');
        self::assertSelectorExists('#order-step[data-step="1"] input[data-order-quantity][min="0"][value="0"]');
        self::assertSelectorCount(2, '.sb-order-steps > *');
        self::assertSelectorNotExists('#order-step input[type="checkbox"]');
        self::assertSelectorExists('[data-order-form-target="previewDetails"][hidden]');
        self::assertSelectorExists('[data-order-form-target="previewEmpty"]:not([hidden])');
        $type = $this->fixture['types'][0]->getId();
        $crawler = $this->browser->submit($crawler->filter('#order-step form')->form(['quantities['.$type.']' => '2']));
        self::assertSelectorExists('#order-step[data-step="2"] form[method="post"]');
        self::assertSelectorExists('[data-order-form-target="previewDetails"]:not([hidden])');
        self::assertSelectorTextContains('[data-order-form-target="previewQuantity"]', '2');
        self::assertSelectorTextContains('[data-order-form-target="previewCards"]', '10');
        self::assertSelectorTextContains('.sb-order-preview-stock', 'Quota restant par type');
        $this->browser->request('GET', $crawler->filter('.sb-order-recap-edit a')->attr('href'));
        self::assertSelectorExists('#order-step[data-step="1"] input[name="quantities['.$type.']"][value="2"]');
        self::assertSelectorExists('[data-order-form-target="previewDetails"]:not([hidden])');
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }

    public function testExhaustedTypesAreDisabledAndPlacedAfterAvailableTypes(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $user->usageFor($this->fixture['types'][0])->setUsed(100);
        $user->usageFor($this->fixture['types'][1])->setUsed(100);
        $this->manager->flush();
        $crawler = $this->browser->request('GET', '/user/commande/new');
        $rows = $crawler->filter('[data-order-form-target="product"]');
        self::assertSame(['Carte Sim 15', 'Carte Sim 20', 'Carte Sim 5', 'Carte Sim 10'], $rows->each(fn ($row) => $row->attr('data-name')));
        self::assertSelectorCount(2, '.sb-order-product.is-unavailable[aria-disabled="true"]');
        self::assertSelectorCount(2, '.sb-order-product.is-unavailable input[disabled][value="0"]');
        self::assertSelectorCount(4, '.sb-order-product.is-unavailable button[disabled]');
        self::assertSelectorExists('.sb-order-product.is-unavailable .sb-order-product-image img');
        self::assertSelectorTextContains('.sb-order-unavailable > summary', 'Voir les cartes indisponibles');
    }

    public function testGroupedOrderUsesOneNumberAndRetainsEveryProductInHistory(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $data = $this->orderConfirmation(2, [0 => 2, 1 => 3]);
        $this->browser->request('POST', '/user/commande/new', $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        $result = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $order = $this->manager->getRepository(Commande::class)->findOneBy(['numero' => $result['orderNumber']]);
        self::assertCount(3, $this->manager->getRepository(Commande::class)->findAll());
        self::assertCount(2, $order->getRequestedItems());
        self::assertSame(25, $order->getQte());
        self::assertSame('61.75', $order->getTotal());
        self::assertNull($order->getTypeSim());
        $this->browser->request('GET', $result['orderUrl']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main-content', 'Carte Sim 5');
        self::assertSelectorTextContains('#main-content', 'Carte Sim 10');
        $this->browser->loginUser($this->fixture['admin']);
        $this->browser->request('GET', '/commande/'.$order->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main-content', 'Carte Sim 10');
        $this->browser->request('GET', '/api/commandes/C12345679');
        self::assertResponseIsSuccessful();
        $scan = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertCount(3, $scan);
        self::assertCount(2, $scan[2]['items']);
    }

    private function orderConfirmation(int $quantity = 1, ?array $selection = null): array
    {
        $crawler = $this->browser->request('GET', '/user/commande/new');
        $values = $crawler->filter('#order-step form')->form()->getPhpValues();
        foreach ($selection ?? [0 => $quantity] as $index => $count) {
            $values['quantities'][$this->fixture['types'][$index]->getId()] = (string) $count;
        }
        $crawler = $this->browser->request('GET', '/user/commande/new', $values);
        self::assertSelectorExists('#order-step[data-step="2"] form[method="post"]');
        self::assertSelectorExists('form[method="post"] input[name="_token"]');
        return $crawler->filter('#order-step form')->form(['confirmed' => '1'])->getPhpValues();
    }

    public function testPaidCheckoutIsAlreadyInvoicedAndMonthlyGenerationSkipsIt(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $data = $this->orderConfirmation(2, [0 => 2, 1 => 3]);
        $this->browser->request('POST', '/user/commande/new', $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $created = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $order = $this->manager->getRepository(Commande::class)->findOneBy(['numero' => $created['orderNumber']]);
        foreach ($order->getRequestedItems() as $item) { $order->recordPrepared($item->getSimType(), $item->getQuantity()); }
        $this->manager->flush();
        $this->browser->loginUser($this->fixture['admin']);
        $crawler = $this->browser->request('GET', '/app/factures');
        $token = $crawler->filter('[data-invoice-workspace-generate-csrf-token-value]')->attr('data-invoice-workspace-generate-csrf-token-value');
        $this->browser->request('POST', '/generate-invoices-fac', [], [], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('0 facture', json_decode($this->browser->getResponse()->getContent(), true)['message']);
        $invoice = $this->manager->getRepository(Facture::class)->findOneBy([], ['id' => 'DESC']);
        self::assertSame(61.75, $invoice->getMontantTTC());
        self::assertSame('Payé', $invoice->getStatutPaiement());
        self::assertCount(2, $invoice->getLigneFactures());
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT factured FROM commande WHERE id = ?', [$order->getId()]));
        $this->browser->request('POST', '/generate-invoices-fac', [], [], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->manager->getRepository(Facture::class)->findAll());
    }

    public function testOrderScannerKeepsCsrfProtectionAndRejectsARepeatedBundle(): void
    {
        $crawler = $this->browser->request('GET', '/management/list/commande/C12345679');
        $token = $crawler->filter('[data-legacy-scan-token-value]')->attr('data-legacy-scan-token-value');
        $payload = json_encode(['chapeletCode' => '02GBA000000001']);
        $this->browser->request('POST', '/api/biper/C12345679', [], [], ['CONTENT_TYPE' => 'application/json'], $payload);
        self::assertResponseStatusCodeSame(403);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token];
        $this->browser->request('POST', '/api/biper/C12345679', [], [], $headers, $payload);
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('success', json_decode($this->browser->getResponse()->getContent(), true));
        $this->browser->request('POST', '/api/biper/C12345679', [], [], $headers, $payload);
        self::assertResponseStatusCodeSame(409);
    }

    public function testInvoicePaymentAndServerSummaryStayConsistent(): void
    {
        $crawler = $this->browser->request('GET', '/app/factures');
        $form = $crawler->filter('form[action="/facture/1/update-paiement"]')->form();
        $data = $form->getPhpValues();
        $data['modePaiement'] = 'Espèces';
        $this->browser->request('POST', '/facture/1/update-paiement', $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        $payload = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($payload['success']);
        self::assertSame('Payé', $this->manager->find(Facture::class, 1)->getStatutPaiement());
        $this->browser->request('GET', '/app/factures/liste', [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $list = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $list['summary']['pending']);
        self::assertEquals(12, $list['summary']['outstanding']);
        self::assertStringContainsString('data-invoice-payment="paid"', $list['html']);
    }

    public function testDeletionKeepsItsJsonContractAndRemovesTheResource(): void
    {
        $crawler = $this->browser->request('GET', '/limitation/1');
        $data = $crawler->filter('form[action="/limitation/1"]')->form()->getPhpValues();
        $this->browser->request('POST', '/limitation/1', $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        self::assertTrue(json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['success']);
        self::assertNull($this->manager->find(Limitation::class, 1));
    }

    public function testBannerCreationAndImageReplacementAcceptMultipartForms(): void
    {
        $createdFiles = [];
        try {
            $crawler = $this->browser->request('GET', '/banner/banner/new');
            $form = $crawler->filter('#main-content form')->form();
            $values = $form->getPhpValues();
            $values['banner']['nom'] = 'Bannière AJAX de test';
            $source = tempnam(sys_get_temp_dir(), 'sb-banner-');
            file_put_contents($source, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jP/IAAAAASUVORK5CYII='));
            $this->browser->request('POST', '/banner/banner/new', $values, ['banner' => ['image' => new UploadedFile($source, 'ajax-banner-test.png', 'image/png', test: true)]]);
            self::assertResponseRedirects('/banner', 303);
            $banner = $this->manager->getRepository(Banner::class)->findOneBy(['nom' => 'Bannière AJAX de test']);
            self::assertNotNull($banner);
            $createdFiles[] = static::getContainer()->getParameter('banners_directory').'/'.$banner->getImage();
            self::assertFileExists($createdFiles[0]);
            $oldImage = $banner->getImage();
            $crawler = $this->browser->request('GET', '/banner/'.$banner->getId().'/edit');
            $values = $crawler->filter('#main-content form')->form()->getPhpValues();
            $source = tempnam(sys_get_temp_dir(), 'sb-banner-');
            file_put_contents($source, file_get_contents($createdFiles[0]));
            $this->browser->request('POST', '/banner/'.$banner->getId().'/edit', $values, ['banner' => ['image' => new UploadedFile($source, 'ajax-banner-test.png', 'image/png', test: true)]]);
            self::assertResponseRedirects('/banner', 303);
            $savedBanner = static::getContainer()->get(EntityManagerInterface::class)->find(Banner::class, $banner->getId());
            $createdFiles[] = static::getContainer()->getParameter('banners_directory').'/'.$savedBanner->getImage();
            self::assertNotSame($oldImage, $savedBanner->getImage());
            self::assertFileExists($createdFiles[1]);
        } finally {
            foreach ($createdFiles as $path) {
                if (str_starts_with(basename($path), 'ajax-banner-test-') && is_file($path)) unlink($path);
            }
            if (isset($source) && is_file($source)) unlink($source);
        }
    }

    public function testMaintenanceGetOnlyDisplaysAConfirmationAndPostRequiresCsrf(): void
    {
        $usage = (new \App\Entity\Usage())
            ->setUser($this->manager->getReference(\App\Entity\User::class, $this->fixture['reseller']->getId()))
            ->setType($this->manager->getReference(\App\Entity\SimType::class, $this->fixture['types'][0]->getId()))
            ->setConsomation(7);
        $this->manager->persist($usage);
        $this->manager->flush();
        foreach (['/admin/usages/reset-consommation', '/geocoding/update-coordinates'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('#main-content form[method="post"][data-sb-confirm] input[name="_token"]');
            self::assertSame(7, (int) $this->manager->getConnection()->fetchOne('SELECT consomation FROM `usage` WHERE id = ?', [$usage->getId()]));
            $this->browser->catchExceptions(true);
            $this->browser->request('POST', $url, ['_token' => 'invalid']);
            self::assertResponseStatusCodeSame(403);
            self::assertSame(7, (int) $this->manager->getConnection()->fetchOne('SELECT consomation FROM `usage` WHERE id = ?', [$usage->getId()]));
            $this->browser->catchExceptions(false);
        }
    }

    public function testSimVisualUploadReplacementValidationAndResellerDisplay(): void
    {
        $paths = [];
        try {
            $crawler = $this->browser->request('GET', '/sim/type/new');
            $values = $crawler->filter('#main-content form')->form()->getPhpValues();
            $values['sim_type'] = array_replace($values['sim_type'], ['nom' => 'Carte spéciale 5', 'prix' => '4.00', 'quotaSimOffertes' => '0']);
            $values['sim_type']['operator'] = (string) $this->manager->getRepository(\App\Entity\ChapeletCodeFormat::class)->findOneBy([])->getId();
            $source = tempnam(sys_get_temp_dir(), 'sb-sim-');
            file_put_contents($source, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jP/IAAAAASUVORK5CYII='));
            $png = file_get_contents($source);
            $this->browser->request('POST', '/sim/type/new', $values, ['sim_type' => ['imageFile' => new UploadedFile($source, 'pochette.png', 'image/png', test: true)]]);
            self::assertResponseRedirects('/sim/type', 303);
            $type = $this->manager->getRepository(SimType::class)->findOneBy(['nom' => 'Carte spéciale 5']);
            self::assertMatchesRegularExpression('/^SIM-[A-F0-9]{32}$/', $type->getCode());
            $filename = $type->getImageFilename();
            self::assertMatchesRegularExpression('/^sim-[a-f0-9]{32}\.png$/', $filename);
            $paths[] = dirname(__DIR__, 2).'/public/uploads/sim-types/'.$filename;
            self::assertFileExists($paths[0]);

            $this->browser->loginUser($this->fixture['reseller']);
            $this->browser->request('GET', '/user/commande/new');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('[data-order-form-target="product"] img[src="/uploads/sim-types/'.$filename.'"]');
            $this->browser->catchExceptions(true);
            $this->browser->request('GET', '/sim/type/'.$type->getId().'/edit');
            self::assertResponseStatusCodeSame(403);
            $this->browser->catchExceptions(false);
            $this->browser->loginUser($this->fixture['admin']);

            $url = '/sim/type/'.$type->getId().'/edit';
            $crawler = $this->browser->request('GET', $url);
            $values = $crawler->filter('#main-content form')->form()->getPhpValues();
            $source = tempnam(sys_get_temp_dir(), 'sb-sim-');
            file_put_contents($source, $png);
            $this->browser->request('POST', $url, $values, ['sim_type' => ['imageFile' => new UploadedFile($source, 'nouveau.png', 'image/png', test: true)]]);
            self::assertResponseRedirects('/sim/type', 303);
            $type = $this->manager->find(SimType::class, $type->getId());
            $this->manager->refresh($type);
            $paths[] = dirname(__DIR__, 2).'/public/uploads/sim-types/'.$type->getImageFilename();
            self::assertFileDoesNotExist($paths[0]);
            self::assertFileExists($paths[1]);

            $crawler = $this->browser->request('GET', $url);
            $values = $crawler->filter('#main-content form')->form()->getPhpValues();
            $source = tempnam(sys_get_temp_dir(), 'sb-sim-');
            file_put_contents($source, 'This is not an image.');
            $this->browser->request('POST', $url, $values, ['sim_type' => ['imageFile' => new UploadedFile($source, 'faux.png', 'image/png', test: true)]]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorExists('#main-content .is-invalid');
            self::assertFileExists($paths[1]);

            $crawler = $this->browser->request('GET', $url);
            $values = $crawler->filter('#main-content form')->form()->getPhpValues();
            $values['sim_type']['removeImage'] = '1';
            $this->browser->request('POST', $url, $values);
            self::assertResponseRedirects('/sim/type', 303);
            $type = $this->manager->find(SimType::class, $type->getId());
            $this->manager->refresh($type);
            self::assertNull($type->getImageFilename());
            self::assertFileDoesNotExist($paths[1]);
            $this->browser->request('GET', $url);
            self::assertSelectorExists('img[data-image-preview-target="preview"][src*="sim-standard-"]');
        } finally {
            foreach ($paths as $path) { if (is_file($path)) unlink($path); }
            if (isset($source) && is_file($source)) unlink($source);
        }
    }

    public function testExistingCatalogHasProductVisualsBeforeAnyUpload(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->request('GET', '/user/commande/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(4, '.sb-order-product-image img');
        foreach ([5, 10, 15, 20] as $amount) {
            self::assertSelectorExists('.sb-order-product-image img[src*="sim-'.$amount.'-"]');
        }
    }

    public function testConfigurationShowsResetAccessOnBothPagesAndRemovesTheLegacyCatalog(): void
    {
        foreach (['/syma/business/config/', '/syma/business/config/'.$this->fixture['config']->getId().'/edit'] as $path) {
            $this->browser->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorCount(1, '#main-content [data-controller="database-reset"]');
            self::assertSelectorTextContains('#main-content [data-action="database-reset#open"]', 'Réinitialiser les données');
            self::assertSelectorExists('#main-content [data-database-reset-enabled-value="true"]');
            self::assertSelectorExists('#main-content input[name="confirmation"][required]');
            self::assertSelectorCount(1, '#main-content dialog.sb-reset-dialog:not([open])');
            self::assertSelectorNotExists('#main-content .sb-database-reset .modal');
            self::assertSelectorCount(4, '#main-content .sb-reset-categories > li');
            self::assertSelectorCount(23, '#main-content .sb-reset-details:not([open]) [data-database-reset-step-key]');
            self::assertSelectorTextContains('#main-content .sb-reset-categories', 'Cadeaux et campagnes');
            self::assertSelectorTextContains('#main-content [data-database-reset-step-key="gift_campaigns"]', 'Toutes les campagnes de cadeaux');
            self::assertSelectorTextContains('#main-content .sb-reset-categories', 'Bonus et consommations');
            self::assertSelectorTextContains('#main-content .sb-reset-preserved', 'Profils de quota et remises');
            self::assertSelectorNotExists('#sb-sim-catalog');
            self::assertSelectorNotExists('[aria-label="État des types de cartes SIM"]');
            self::assertSelectorExists('a[href="/syma/business/config/#sb-database-reset"]');
        }
    }

    public function testResetAccessStaysVisibleWhenTheServerDisablesDeletion(): void
    {
        $previous = $_SERVER['DATABASE_RESET_ENABLED'] ?? null;
        $_SERVER['DATABASE_RESET_ENABLED'] = '0';
        $kernel = $this->createMock(\Symfony\Component\HttpKernel\KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('prod');
        static::getContainer()->set(\App\Service\DatabaseResetPolicy::class, new \App\Service\DatabaseResetPolicy($kernel));
        try {
            foreach (['/syma/business/config/', '/syma/business/config/'.$this->fixture['config']->getId().'/edit'] as $path) {
                $this->browser->request('GET', $path);
                self::assertResponseIsSuccessful();
                self::assertSelectorExists('#main-content [data-database-reset-enabled-value="false"]');
                self::assertSelectorExists('#main-content [data-action="database-reset#open"]:not([disabled])');
                self::assertSelectorExists('#main-content input[name="confirmation"][disabled]');
                self::assertSelectorExists('#main-content [data-database-reset-target="confirmButton"][disabled]');
                self::assertSelectorTextContains('#main-content .sb-database-reset', 'DATABASE_RESET_ENABLED=1');
            }
        } finally {
            if ($previous === null) unset($_SERVER['DATABASE_RESET_ENABLED']);
            else $_SERVER['DATABASE_RESET_ENABLED'] = $previous;
        }
    }

    public function testLegacyScannersAndTourPositionsUseFragmentSafeControllers(): void
    {
        foreach (['/management/list/commande/C12345679', '/management/list/commande/comptoir/2'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('[data-controller="legacy-scan"] form[data-action="submit->legacy-scan#submit"]');
            self::assertSelectorExists('[data-legacy-scan-target="input"]');
            self::assertSelectorNotExists('#main-content script');
        }
        $this->browser->request('GET', '/tournee/tournee/1');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-tournee-position-target="status"]');
        self::assertSelectorTextContains('#main-content button[type="submit"]', 'Confirmer la livraison');
        self::assertResponseHeaderSame('Permissions-Policy', 'camera=(), geolocation=(self), microphone=(), payment=(), usb=()');
    }
}
