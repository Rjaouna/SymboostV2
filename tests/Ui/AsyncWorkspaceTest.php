<?php

namespace App\Tests\Ui;

use App\Entity\Facture;
use App\Entity\Limitation;
use App\Entity\User;
use App\Entity\Banner;
use App\Entity\Commande;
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
        foreach (['/app/utilisateurs/revendeurs', '/quota', '/limitation', '/sim/type', '/zone/', '/commande'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('#main-content a[data-sb-panel]');
            self::assertSelectorExists('dialog#sb-entity-dialog[aria-labelledby]');
            self::assertSelectorExists('dialog#sb-confirm-dialog[aria-describedby]');
            self::assertSelectorExists('#sb-confirm-dialog form[method="dialog"]');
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
        $before = (int) $user->getSim5Usage();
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
        self::assertSame($before + 2, (int) $savedUser->getSim5Usage());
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
        $user->setSim5Usage(100);
        $this->manager->flush();
        $this->browser->request('POST', '/user/commande/new', $data, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(422);
        $error = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertStringContainsString('Quantité invalide', $error['message']);
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }

    public function testOrderWizardInvalidStepSelectionReturnsToTheRelevantForm(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->request('GET', '/user/commande/new', ['step' => 3, 'simType' => $this->fixture['types'][0]->getId(), 'quantity' => 99999]);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#order-step[data-step="2"] input[name="quantity"]');
        self::assertSelectorTextContains('[data-order-form-target="feedback"]', 'Vérifiez la quantité');
        $this->browser->request('GET', '/user/commande/new', ['step' => 3, 'simType' => 99999, 'quantity' => 1]);
        self::assertSelectorExists('#order-step[data-step="1"] select[name="simType"]');
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }

    public function testOrderPreviewOnlyShowsInformationForTheCurrentStep(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $crawler = $this->browser->request('GET', '/user/commande/new');
        self::assertSelectorExists('#order-step[data-step="1"] .sb-order-preview');
        self::assertSelectorNotExists('.sb-order-preview [data-order-form-target="previewQuantity"]');
        self::assertSelectorNotExists('.sb-order-preview [data-order-form-target="previewCards"]');
        self::assertSelectorNotExists('.sb-order-preview [data-order-form-target="previewTotal"]');
        self::assertSelectorTextNotContains('.sb-order-preview', 'À définir');

        $crawler = $this->browser->submit($crawler->filter('#order-step form')->form(['simType' => (string) $this->fixture['types'][0]->getId()]));
        self::assertSelectorExists('#order-step[data-step="2"]');
        self::assertSelectorExists('[data-order-form-target="previewDetails"][hidden]');
        self::assertSelectorExists('[data-order-form-target="previewEmpty"]:not([hidden])');

        $crawler = $this->browser->submit($crawler->filter('#order-step form')->form(['quantity' => '2']));
        self::assertSelectorExists('#order-step[data-step="3"]');
        self::assertSelectorExists('[data-order-form-target="previewDetails"]:not([hidden])');
        self::assertSelectorTextContains('[data-order-form-target="previewQuantity"]', '2');
        self::assertSelectorTextContains('[data-order-form-target="previewCards"]', '10');
        self::assertSelectorTextContains('.sb-order-preview-stock', 'Après cette commande');

        $this->browser->request('GET', $crawler->filter('a[aria-label="Modifier le type de carte SIM"]')->attr('href'));
        self::assertSelectorExists('#order-step[data-step="1"] input[name="quantity"][value="2"]');
        self::assertSelectorNotExists('.sb-order-preview [data-order-form-target="previewQuantity"]');
        self::assertSelectorNotExists('.sb-order-preview [data-order-form-target="previewTotal"]');
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }

    private function orderConfirmation(int $quantity = 1): array
    {
        $crawler = $this->browser->request('GET', '/user/commande/new');
        $crawler = $this->browser->submit($crawler->filter('#order-step form')->form(['simType' => (string) $this->fixture['types'][0]->getId()]));
        self::assertSelectorExists('#order-step[data-step="2"]');
        $crawler = $this->browser->submit($crawler->filter('#order-step form')->form(['quantity' => (string) $quantity]));
        self::assertSelectorExists('#order-step[data-step="3"]');
        self::assertSelectorExists('form[method="post"] input[name="_token"]');
        return $crawler->filter('#order-step form')->form(['confirmed' => '1'])->getPhpValues();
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
        foreach (['/admin/usages/reset-consommation', '/geocoding/update-coordinates'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('#main-content form[method="post"][data-sb-confirm] input[name="_token"]');
            $this->browser->catchExceptions(true);
            $this->browser->request('POST', $url, ['_token' => 'invalid']);
            self::assertResponseStatusCodeSame(403);
            $this->browser->catchExceptions(false);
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
