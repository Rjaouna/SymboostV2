<?php

namespace App\Tests\Ui;

use App\Entity\{Commande, OrderCheckout};
use App\Service\StripeCheckoutGateway;
use App\Tests\Support\{AsyncUiEnvironment, StripeTestGateway, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class StripeCheckoutTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private StripeTestGateway $stripe;
    private array $fixture;
    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(true);
        $this->stripe = new StripeTestGateway();
        static::getContainer()->set(StripeCheckoutGateway::class, $this->stripe);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $fixtures = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $fixtures = new EntityManager($this->manager->getConnection(), $fixtures->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtures);
        $this->fixture = AsyncUiEnvironment::seed($fixtures);
        $this->browser->loginUser($this->fixture['reseller']);
    }
    private function checkout(array $postOverrides = []): OrderCheckout
    {
        $page = $this->browser->request('GET', '/user/commande/new');
        $input = $page->filter('#order-step form')->form()->getPhpValues();
        $input['quantities'][$this->fixture['types'][0]->getId()] = '1';
        $page = $this->browser->request('GET', '/user/commande/new', $input);
        self::assertSelectorTextContains('[data-order-form-target="submit"]', 'Payer et commander');
        $confirmation = $page->filter('#order-step form')->form(['confirmed' => '1'])->getPhpValues();
        $this->browser->request('POST', '/user/commande/new', array_replace($confirmation, $postOverrides), [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        $payload = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $checkout = $this->manager->getRepository(OrderCheckout::class)->findOneBy([]);
        self::assertSame('/paiement/'.$checkout->getId(), $payload['checkoutUrl']);
        return $checkout;
    }
    private function webhook(array $session, string $type = 'checkout.session.completed'): void
    {
        $body = json_encode(['id' => 'evt_offline', 'object' => 'event', 'type' => $type, 'data' => ['object' => $session]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_offline');
        $this->browser->request('POST', '/stripe/webhook', [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $body);
    }

    private function sessionToken(OrderCheckout $checkout): string
    {
        $page = $this->browser->request('GET', '/paiement/'.$checkout->getId());
        return $page->filter('[data-controller="stripe-checkout"]')->attr('data-stripe-checkout-token-value');
    }

    public function testThePaymentEmailComesFromTheLoggedInResellerRatherThanThePostedForm(): void
    {
        $checkout = $this->checkout(['customer_email' => 'attaquant@example.test', 'email' => 'autre@example.test']);
        self::assertSame($this->fixture['reseller']->getEmail(), $checkout->getCustomerEmail());
        self::assertSame($this->fixture['reseller']->getEmail(), $this->stripe->sessions[$checkout->getSessionId()]['customer_email']);
        self::assertNotSame('attaquant@example.test', $checkout->getCustomerEmail());
    }

    public function testAnExistingCardPaymentCanOpenThePrefilledFormWithoutADuplicateReservation(): void
    {
        $checkout = $this->checkout();
        (new \ReflectionProperty(OrderCheckout::class, 'customerEmail'))->setValue($checkout, null);
        $this->manager->flush();
        $page = $this->browser->request('GET', '/paiement/'.$checkout->getId());
        self::assertSelectorNotExists('[data-controller="stripe-checkout"]');
        $this->browser->submit($page->selectButton('Afficher le formulaire prérempli')->form());
        self::assertResponseStatusCodeSame(303);
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="stripe-checkout"]');
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM order_checkout WHERE status = 'pending'"));
        self::assertSame($this->fixture['reseller']->getEmail(), $this->manager->getConnection()->fetchOne("SELECT customer_email FROM order_checkout WHERE status = 'pending'"));
    }

    public function testEmbeddedCheckoutKeepsTheCustomerInTheAppAndDoesNotExposeItsSecretInHtml(): void
    {
        $checkout = $this->checkout();
        $token = $this->sessionToken($checkout);
        self::assertSelectorExists('[data-controller="stripe-checkout"]');
        self::assertSelectorExists('a[href="/paiement/'.$checkout->getId().'"]');
        self::assertSelectorTextContains('.sb-checkout-products', 'Carte Sim 5');
        self::assertResponseHeaderSame('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        self::assertStringContainsString('payment=(self "https://js.stripe.com" "https://checkout.stripe.com")', $this->browser->getResponse()->headers->get('Permissions-Policy'));
        self::assertStringNotContainsString('_secret_offline', $this->browser->getResponse()->getContent());
        $this->browser->request('POST', '/paiement/'.$checkout->getId().'/session', ['_token' => $token]);
        self::assertResponseIsSuccessful();
        $payload = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertSame('pending', $payload['status']);
        self::assertSame($checkout->getSessionId().'_secret_offline', $payload['clientSecret']);
        self::assertSame('pk_test_offline', $payload['publishableKey']);
        self::assertSame('elements', $payload['integration']);
        self::assertSame($checkout->getAmountCents(), $payload['amountCents']);
        self::assertSame('eur', $payload['currency']);
        self::assertSame($this->fixture['reseller']->getEmail(), $payload['customerEmail']);
        self::assertTrue($this->browser->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertNull($checkout->getOrder());
    }

    public function testEmbeddedSessionRequiresCsrfAndBelongsOnlyToItsCustomer(): void
    {
        $checkout = $this->checkout();
        $token = $this->sessionToken($checkout);
        $path = '/paiement/'.$checkout->getId().'/session';
        $this->browser->request('POST', $path, ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $this->browser->loginUser($this->fixture['admin']);
        $this->browser->request('POST', $path, ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        $this->browser->request('GET', $path);
        self::assertResponseStatusCodeSame(405);
        self::assertNull($checkout->getOrder());
    }

    public function testEmbeddedCompletionDoesNotReturnAClientSecretOrDuplicateTheOrder(): void
    {
        $checkout = $this->checkout();
        $token = $this->sessionToken($checkout);
        $this->stripe->pay($checkout->getSessionId());
        $this->browser->request('POST', '/paiement/'.$checkout->getId().'/session', ['_token' => $token]);
        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'paid'], json_decode($this->browser->getResponse()->getContent(), true));
        self::assertNotNull($this->manager->getConnection()->fetchOne('SELECT order_id FROM order_checkout WHERE id = ?', [$checkout->getId()]));
        $this->browser->request('POST', '/paiement/'.$checkout->getId().'/session', ['_token' => $token]);
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->manager->getRepository(Commande::class)->findAll());
    }

    public function testEmbeddedExpiredOrProcessingPaymentIsNeverMountedAgain(): void
    {
        $checkout = $this->checkout();
        $token = $this->sessionToken($checkout);
        $id = $checkout->getSessionId();
        $this->stripe->sessions[$id]['status'] = 'complete';
        $this->stripe->sessions[$id]['payment_intent'] = 'pi_processing';
        $this->browser->request('POST', '/paiement/'.$checkout->getId().'/session', ['_token' => $token]);
        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'processing'], json_decode($this->browser->getResponse()->getContent(), true));
        self::assertNull($checkout->getOrder());
        $this->stripe->sessions[$id]['status'] = 'expired';
        $this->browser->request('POST', '/paiement/'.$checkout->getId().'/session', ['_token' => $token]);
        self::assertSame(['status' => 'expired'], json_decode($this->browser->getResponse()->getContent(), true));
    }

    public function testInvalidRemoteAmountKeepsReservationAndNeverDisclosesASecret(): void
    {
        $checkout = $this->checkout();
        $token = $this->sessionToken($checkout);
        $this->stripe->sessions[$checkout->getSessionId()]['amount_total']++;
        $this->browser->request('POST', '/paiement/'.$checkout->getId().'/session', ['_token' => $token]);
        self::assertResponseStatusCodeSame(503);
        self::assertStringNotContainsString('clientSecret', $this->browser->getResponse()->getContent());
        self::assertNull($checkout->getOrder());
        self::assertSame('pending', $checkout->getStatus());
    }

    public function testEmbeddedResumeStaysOnTheApplicationPage(): void
    {
        $checkout = $this->checkout();
        (new \ReflectionProperty(OrderCheckout::class, 'sessionId'))->setValue($checkout, null);
        $this->manager->flush();
        $this->stripe->sessions = [];
        $page = $this->browser->request('GET', '/paiement/'.$checkout->getId());
        $this->browser->submit($page->selectButton('Réessayer le paiement')->form());
        self::assertResponseRedirects('/paiement/'.$checkout->getId(), 303);
        self::assertCount(1, $this->stripe->sessions);
    }

    public function testTheLegacyFormIsReplacedByAnExplicitCardOnlyResume(): void
    {
        $checkout = $this->checkout();
        (new \ReflectionProperty(OrderCheckout::class, 'uiMode'))->setValue($checkout, 'embedded_page');
        $this->manager->flush();
        $page = $this->browser->request('GET', '/paiement/'.$checkout->getId());
        self::assertSelectorNotExists('[data-controller="stripe-checkout"]');
        self::assertSelectorNotExists('.sb-banner-strip');
        $this->browser->submit($page->selectButton('Afficher le paiement par carte')->form());
        self::assertResponseStatusCodeSame(303);
        $target = $this->browser->getResponse()->headers->get('Location');
        self::assertStringStartsWith('/paiement/', $target);
        self::assertNotSame('/paiement/'.$checkout->getId(), $target);
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.sb-checkout-summary');
        self::assertSelectorExists('[data-controller="stripe-checkout"]');
        self::assertSelectorNotExists('.sb-banner-strip');
        self::assertCount(2, $this->manager->getRepository(OrderCheckout::class)->findAll());
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }

    public function testAnEmbeddedCardPageCanSwitchToTheSimplifiedFormWithoutConfirmingAnOrder(): void
    {
        $source = $this->checkout();
        (new \ReflectionProperty(OrderCheckout::class, 'uiMode'))->setValue($source, 'embedded_card');
        $this->stripe->sessions[$source->getSessionId()]['ui_mode'] = 'embedded_page';
        $this->manager->flush();
        $page = $this->browser->request('GET', '/paiement/'.$source->getId());
        self::assertSelectorNotExists('[data-controller="stripe-checkout"]');
        $this->browser->submit($page->selectButton('Afficher le formulaire simplifié')->form());
        self::assertResponseStatusCodeSame(303);
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[data-action="submit->stripe-checkout#pay"]');
        self::assertSelectorNotExists('input[type="email"]');
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne("SELECT COUNT(*) FROM order_checkout WHERE status = 'pending'"));
        self::assertSame('elements_card', $this->manager->getConnection()->fetchOne("SELECT ui_mode FROM order_checkout WHERE status = 'pending'"));
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
    }
    public function testCheckoutOnlyConfirmsAfterSignedStripeNotificationAndDoesNotDuplicate(): void
    {
        $checkout = $this->checkout();
        self::assertCount(2, $this->manager->getRepository(Commande::class)->findAll());
        $session = $this->stripe->pay($checkout->getSessionId());
        $this->webhook($session);
        self::assertResponseIsSuccessful();
        $this->webhook($session);
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->manager->getRepository(Commande::class)->findAll());
        $this->browser->request('GET', '/paiement/'.$checkout->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Votre commande est confirmée');
        self::assertSelectorTextContains('#main-content', 'Voir ma facture réglée');
        self::assertResponseHeaderSame('Cross-Origin-Opener-Policy', 'same-origin');
        self::assertTrue($this->browser->getResponse()->headers->hasCacheControlDirective('no-store'));
    }
    public function testRedirectQueryCannotInventPaymentAndAnotherAccountCannotReadIt(): void
    {
        $checkout = $this->checkout();
        $this->browser->request('GET', '/paiement/'.$checkout->getId().'?payment_status=paid&success=1');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Finaliser votre paiement');
        self::assertNull($checkout->getOrder());
        $this->browser->loginUser($this->fixture['admin']);
        $this->browser->request('GET', '/paiement/'.$checkout->getId());
        self::assertResponseStatusCodeSame(404);
    }
    public function testInvalidWebhookSignatureAndCancellationWithoutCsrfDoNotChangeState(): void
    {
        $checkout = $this->checkout();
        $this->browser->request('POST', '/stripe/webhook', [], [], ['HTTP_STRIPE_SIGNATURE' => 'invalid'], '{}');
        self::assertResponseStatusCodeSame(400);
        $this->browser->request('POST', '/paiement/'.$checkout->getId().'/annuler', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('pending', $checkout->getStatus());
    }
    public function testExplicitCancellationUsesStripeExpirationAndFreesTheReservation(): void
    {
        $checkout = $this->checkout();
        $page = $this->browser->request('GET', '/paiement/'.$checkout->getId());
        $form = $page->selectButton('Annuler cette tentative')->form();
        $this->browser->submit($form);
        self::assertResponseRedirects('/paiement/'.$checkout->getId(), 303);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('h1', 'Paiement annulé ou expiré');
        self::assertNull($checkout->getOrder());
        $link = $this->browser->getCrawler()->selectLink('Recomposer ma commande')->link()->getUri();
        parse_str(parse_url($link, PHP_URL_QUERY), $query);
        self::assertSame('1', $query['quantities'][$this->fixture['types'][0]->getId()]);
    }

    private function simulateLegacyConflict(OrderCheckout $checkout): void
    {
        (new \ReflectionProperty(OrderCheckout::class, 'sessionId'))->setValue($checkout, null);
        (new \ReflectionProperty(OrderCheckout::class, 'sessionUrl'))->setValue($checkout, null);
        $this->manager->flush();
        $this->stripe->sessions = [];
        $this->stripe->creationError = \Stripe\Exception\IdempotencyException::factory('Parameters changed.', 400);
    }

    public function testRetryOfLegacyConflictClosesTheAttemptInsteadOfShowingAnEndlessError(): void
    {
        $checkout = $this->checkout();
        $this->simulateLegacyConflict($checkout);
        $page = $this->browser->request('GET', '/paiement/'.$checkout->getId());
        $this->browser->submit($page->selectButton('Réessayer le paiement')->form());
        self::assertResponseRedirects('/paiement/'.$checkout->getId(), 303);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('h1', 'Paiement annulé ou expiré');
        self::assertSelectorTextContains('#main-content', 'Votre quota réservé a été libéré.');
        self::assertSelectorTextNotContains('#main-content', 'temporairement indisponible');
        self::assertNull($checkout->getOrder());
    }

    public function testCancellationOfLegacyConflictWorksWithoutAnAttachedSession(): void
    {
        $checkout = $this->checkout();
        $this->simulateLegacyConflict($checkout);
        $page = $this->browser->request('GET', '/paiement/'.$checkout->getId());
        $this->browser->submit($page->selectButton('Annuler cette tentative')->form());
        self::assertResponseRedirects('/paiement/'.$checkout->getId(), 303);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('h1', 'Paiement annulé ou expiré');
        self::assertSame('expired', $this->manager->getConnection()->fetchOne('SELECT status FROM order_checkout WHERE id = ?', [$checkout->getId()]));
        self::assertNull($checkout->getOrder());
    }
}
