<?php

namespace App\Tests\Service;

use App\Entity\{Commande, Facture, OrderCheckout, ShippingAddress, SimType};
use App\Repository\SymaBusinessConfigRepository;
use App\Service\{CheckoutQuotaReservations, InvoiceNumberingService, OrderCheckoutService, OrderNumberingService, ResellerOrderCart, ResellerOrderService, SimOrderAvailability, SimUsageUpdater};
use App\Tests\Support\{AsyncUiEnvironment, StripeTestGateway, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class OrderCheckoutServiceTest extends TestCase
{
    private EntityManager $manager;
    private array $fixture;
    private StripeTestGateway $stripe;
    private OrderCheckoutService $payments;
    private SimOrderAvailability $availability;
    private SimType $type;
    private array $input;
    private array $quote;
    private LoggerInterface $logger;
    protected function setUp(): void
    {
        $this->manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $this->manager->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        SurpriseGiftEnvironment::schema($this->manager);
        $this->fixture = AsyncUiEnvironment::seed($this->manager);
        $this->type = (new SimType())->setNom('Sans stock informatique')->setPrix('2.00')->setQuotaLimit($this->fixture['quota'], 3);
        $this->manager->persist($this->type);
        $this->manager->flush();
        $this->stripe = new StripeTestGateway();
        $cart = new ResellerOrderCart();
        $this->availability = new SimOrderAvailability(reservations: new CheckoutQuotaReservations($this->manager->getConnection()));
        $orders = new ResellerOrderService($this->manager, $cart, $this->availability, new SimUsageUpdater($this->manager, $this->availability), new OrderNumberingService($this->manager->getConnection()));
        $numbering = new InvoiceNumberingService($this->manager->getConnection(), new SymaBusinessConfigRepository(SurpriseGiftEnvironment::registry($this->manager)));
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->payments = new OrderCheckoutService($this->manager, $this->stripe, $this->availability, $cart, $orders, SurpriseGiftEnvironment::invoices($this->manager), $numbering, $this->logger);
        $this->input = ['quantities' => [$this->type->getId() => 2]];
        $this->quote = $cart->quote($cart->select($this->input, [$this->availability->option($this->fixture['reseller'], $this->type)]));
    }
    private function start(): OrderCheckout { return $this->payments->start($this->fixture['reseller'], $this->input, str_repeat('a', 32), $this->quote); }
    private function rowCount(string $table): int { return (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table); }

    private function shippingAddress(): ShippingAddress
    {
        $address = new ShippingAddress($this->fixture['reseller']);
        $address->label = 'Entrepôt'; $address->recipient = 'Service réception'; $address->addressLine1 = '8 rue du Dépôt';
        $address->postalCode = '59000'; $address->city = 'Lille';
        $this->manager->persist($address); $this->manager->flush();
        $this->input['shippingAddress'] = (string) $address->getId();
        return $address;
    }

    public function testThePaidOrderKeepsTheDestinationConfirmedBeforeTheAddressWasEditedAndArchived(): void
    {
        $address = $this->shippingAddress(); $snapshot = $address->snapshot();
        $checkout = $this->start();
        $address->addressLine1 = 'Adresse modifiée après confirmation'; $address->archive(); $this->manager->flush();
        $this->payments->resume($checkout);
        self::assertSame($snapshot, $checkout->getShippingAddressSnapshot());
        $this->stripe->pay($checkout->getSessionId()); $this->payments->synchronize($checkout);
        self::assertSame('paid', $checkout->getStatus());
        self::assertSame($snapshot, $checkout->getOrder()->getShippingAddressSnapshot());
        $id = $checkout->getOrder()->getId(); $this->manager->clear();
        self::assertSame($snapshot, $this->manager->find(Commande::class, $id)->getShippingAddressSnapshot());
    }

    public function testAnAddressChangedSinceThePreviewCannotReserveQuotaOrStartStripe(): void
    {
        $address = $this->shippingAddress(); $confirmed = $address->snapshot();
        $address->addressLine1 = 'Nouvelle adresse'; $this->manager->flush();
        try {
            $this->payments->start($this->fixture['reseller'], $this->input, str_repeat('a', 32), $this->quote, $confirmed);
            self::fail('A changed destination must be reviewed.');
        } catch (\DomainException $error) { self::assertStringContainsString('adresse de livraison a changé', $error->getMessage()); }
        self::assertSame(0, $this->stripe->creates); self::assertSame(0, $this->rowCount('order_checkout'));
    }

    public function testAnArchivedAddressCannotBeUsedForANewCheckout(): void
    {
        $address = $this->shippingAddress(); $address->archive(); $this->manager->flush();
        try { $this->start(); self::fail('An archived address must be rejected.'); }
        catch (\DomainException $error) { self::assertStringContainsString('adresse de livraison valide', $error->getMessage()); }
        self::assertSame(0, $this->stripe->creates); self::assertSame(0, $this->rowCount('order_checkout'));
    }

    public function testAConfirmationRetryIgnoresJsonKeyOrderingAndKeepsOneReservation(): void
    {
        $address = $this->shippingAddress(); $snapshot = $address->snapshot();
        $checkout = $this->payments->start($this->fixture['reseller'], $this->input, str_repeat('a', 32), $this->quote, $snapshot);
        (new \ReflectionProperty(OrderCheckout::class, 'shippingAddressSnapshot'))->setValue($checkout, array_reverse($snapshot, true)); $this->manager->flush();
        $retry = $this->payments->start($this->fixture['reseller'], $this->input, str_repeat('a', 32), $this->quote, $snapshot);
        self::assertSame($checkout->getId(), $retry->getId()); self::assertSame(1, $this->stripe->creates);
        self::assertSame(1, $this->rowCount('order_checkout'));
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }

    public function testALegacyReplacementKeepsTheFrozenDestinationRatherThanTheNewDefault(): void
    {
        $address = $this->shippingAddress(); $snapshot = $address->snapshot();
        $checkout = $this->legacyCheckout();
        $address->archive(); $this->manager->flush();
        $replacement = $this->payments->useCardOnly($checkout);
        self::assertSame($snapshot, $replacement->getShippingAddressSnapshot());
        self::assertNotSame($checkout->getId(), $replacement->getId());
    }

    public function testAHistoricalReplacementDoesNotInventADestination(): void
    {
        $checkout = $this->legacyCheckout();
        (new \ReflectionProperty(OrderCheckout::class, 'shippingAddressSnapshot'))->setValue($checkout, null); $this->manager->flush();
        self::assertNull($this->payments->useCardOnly($checkout)->getShippingAddressSnapshot());
    }

    private function legacyCheckout(): OrderCheckout
    {
        $checkout = $this->start();
        (new \ReflectionProperty(OrderCheckout::class, 'uiMode'))->setValue($checkout, 'embedded_page');
        $this->manager->flush();
        return $checkout;
    }

    public function testTheAuthenticatedEmailIsFrozenAndPersistedForPaymentRetries(): void
    {
        $checkout = $this->start();
        $original = $this->fixture['reseller']->getEmail();
        self::assertSame($original, $checkout->getCustomerEmail());
        self::assertSame($original, $this->stripe->sessions[$checkout->getSessionId()]['customer_email']);
        $this->fixture['reseller']->setEmail('nouvelle-adresse@example.test');
        $this->manager->flush();
        $this->payments->resume($checkout);
        self::assertSame($original, $checkout->getCustomerEmail());
        self::assertSame($original, $this->manager->getConnection()->fetchOne('SELECT customer_email FROM order_checkout WHERE id = ?', [$checkout->getId()]));
        self::assertSame(1, $this->stripe->creates);
    }

    public function testAnOldCardSessionWithoutAnEmailCanBeResumedWithTheAccountEmail(): void
    {
        $source = $this->start();
        (new \ReflectionProperty(OrderCheckout::class, 'customerEmail'))->setValue($source, null);
        $this->manager->flush();
        $replacement = $this->payments->useCardOnly($source);
        self::assertNotSame($source->getId(), $replacement->getId());
        self::assertSame('expired', $source->getStatus());
        self::assertSame($this->fixture['reseller']->getEmail(), $replacement->getCustomerEmail());
        self::assertSame($replacement->getId(), $this->payments->useCardOnly($source)->getId());
        self::assertSame(2, $this->stripe->creates);
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }

    public function testReplacingAnUnpaidLegacyCheckoutIsIdempotentAndKeepsOneQuotaReservation(): void
    {
        $source = $this->legacyCheckout();
        $replacement = $this->payments->useCardOnly($source);
        self::assertNotSame($source->getId(), $replacement->getId());
        self::assertTrue($replacement->isCardOnly());
        self::assertSame('expired', $source->getStatus());
        self::assertSame('expired', $this->stripe->sessions[$source->getSessionId()]['status']);
        self::assertSame($source->getAmountCents(), $replacement->getAmountCents());
        self::assertSame($source->getQuantities(), $replacement->getQuantities());
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        self::assertSame($replacement->getId(), $this->payments->useCardOnly($source)->getId());
        self::assertSame(2, $this->rowCount('order_checkout'));
        self::assertSame(2, $this->stripe->creates);
        self::assertSame(2, $this->rowCount('commande'));
    }

    public function testReplacingALegacyAttemptThatWasJustPaidCannotStartAnotherPayment(): void
    {
        $source = $this->legacyCheckout();
        $this->stripe->pay($source->getSessionId());
        self::assertSame($source, $this->payments->useCardOnly($source));
        self::assertSame('paid', $source->getStatus());
        self::assertSame(1, $this->rowCount('order_checkout'));
        self::assertSame(1, $this->stripe->creates);
        self::assertSame(3, $this->rowCount('commande'));
    }

    public function testAProcessingLegacyPaymentKeepsItsSessionAndCannotBeReplaced(): void
    {
        $source = $this->legacyCheckout();
        $this->stripe->sessions[$source->getSessionId()]['status'] = 'complete';
        $this->stripe->sessions[$source->getSessionId()]['payment_intent'] = 'pi_processing';
        self::assertSame($source, $this->payments->useCardOnly($source));
        self::assertSame('pending', $source->getStatus());
        self::assertSame(1, $this->rowCount('order_checkout'));
        self::assertSame(1, $this->stripe->creates);
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }

    public function testAnUnverifiedLostLegacySessionCannotBeReplacedOrReleaseQuota(): void
    {
        $source = $this->legacyCheckout();
        $this->loseSessionId($source);
        $this->stripe->recoveryError = \Stripe\Exception\ApiConnectionException::factory('Unavailable');
        try { $this->payments->useCardOnly($source); self::fail('Unverified payment replaced'); }
        catch (\Stripe\Exception\ApiConnectionException) {}
        self::assertSame('pending', $source->getStatus());
        self::assertSame(1, $this->rowCount('order_checkout'));
        self::assertSame(1, $this->stripe->creates);
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }

    public function testNoStockIsRequiredAndOnlyQuotaIsReservedBeforePayment(): void
    {
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM carte_sim WHERE type_id = ?', [$this->type->getId()]));
        $checkout = $this->start();
        self::assertSame('pending', $checkout->getStatus());
        self::assertNull($checkout->getOrder());
        self::assertSame(2, $this->rowCount('commande'));
        self::assertSame(0, $this->rowCount('commande_item'));
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        self::assertNull($this->fixture['reseller']->usageFor($this->type));
        $this->stripe->pay($checkout->getSessionId());
        $this->payments->synchronize($checkout);
        self::assertSame('paid', $checkout->getStatus());
        self::assertSame('20.00', $checkout->getOrder()->getTotal());
        self::assertSame('en_attente', $checkout->getOrder()->getStatus());
        self::assertSame(10, $checkout->getOrder()->getQte());
        self::assertSame(2, $this->fixture['reseller']->usageFor($this->type)->getUsed());
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        self::assertSame('Payé', $checkout->getInvoice()->getStatutPaiement());
        self::assertSame('Stripe', $checkout->getInvoice()->getModePaiement());
        self::assertTrue($checkout->getOrder()->isFactured());
        $id = $checkout->getId();
        $this->manager->clear();
        self::assertSame('paid', $this->manager->find(OrderCheckout::class, $id)->getStatus());
    }
    public function testDuplicateConfirmationsAndEventsCreateOneOrderAndInvoice(): void
    {
        $checkout = $this->start();
        self::assertSame($checkout->getId(), $this->start()->getId());
        self::assertSame(1, $this->stripe->creates);
        $session = $this->stripe->pay($checkout->getSessionId());
        $event = ['type' => 'checkout.session.completed', 'data' => ['object' => $session]];
        $this->payments->receive($event);
        $this->payments->receive($event);
        $this->payments->receive(['type' => 'checkout.session.expired', 'data' => ['object' => $session]]);
        self::assertSame($checkout->getId(), $this->start()->getId());
        self::assertSame(3, $this->rowCount('commande'));
        self::assertSame(1, $this->rowCount('commande_item'));
        self::assertSame(3, $this->rowCount('facture'));
        self::assertSame(2, $this->fixture['reseller']->usageFor($this->type)->getUsed());
    }
    public function testUnpaidPaymentDoesNotConfirmAndCancellationReleasesQuota(): void
    {
        $checkout = $this->start();
        $this->payments->synchronize($checkout);
        self::assertNull($checkout->getOrder());
        $this->payments->cancel($checkout);
        self::assertSame('expired', $checkout->getStatus());
        self::assertSame(3, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        self::assertSame(2, $this->rowCount('commande'));
        self::assertSame(2, $this->rowCount('facture'));
    }
    public function testLocalExpirationNeverReleasesAnOpenStripePayment(): void
    {
        $checkout = $this->start();
        (new \ReflectionProperty(OrderCheckout::class, 'expiresAt'))->setValue($checkout, new \DateTimeImmutable('-1 day'));
        $this->manager->flush();
        $this->payments->synchronize($checkout);
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        $session = $this->stripe->cancel($checkout->getSessionId());
        $this->payments->receive(['type' => 'checkout.session.expired', 'data' => ['object' => $session]]);
        self::assertSame(3, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }
    public function testPaidQuoteKeepsItsPriceNameAndBundleFormatWhenCatalogueChanges(): void
    {
        $checkout = $this->start();
        $this->type->setPrix('999.00')->setNom('Nouveau nom')->setCardsPerBundle(10);
        $this->manager->flush();
        $this->stripe->pay($checkout->getSessionId());
        $this->payments->synchronize($checkout);
        $item = $checkout->getOrder()->getRequestedItems()->first();
        self::assertSame(200, $item->getUnitPriceCents());
        self::assertSame(5, $item->getCardsPerBundle());
        self::assertSame('Sans stock informatique', $item->getTypeName());
        self::assertSame('20.00', $checkout->getOrder()->getTotal());
    }
    public function testFreeCheckoutNeedsNoStripeConfigurationAndIsNotBilledAgain(): void
    {
        $this->type->setPrix('0.00');
        $this->manager->flush();
        $cart = new ResellerOrderCart();
        $this->quote = $cart->quote($cart->select($this->input, [$this->availability->option($this->fixture['reseller'], $this->type)]));
        $this->stripe->ready = false;
        $checkout = $this->start();
        self::assertSame('paid', $checkout->getStatus());
        self::assertSame('0.00', $checkout->getOrder()->getTotal());
        self::assertSame('Sans paiement', $checkout->getInvoice()->getModePaiement());
        self::assertSame(0, $this->stripe->creates);
        self::assertSame(2, $this->fixture['reseller']->usageFor($this->type)->getUsed());
        $checkout->getOrder()->setStatus('validee');
        $this->manager->flush();
        self::assertSame(0, SurpriseGiftEnvironment::invoices($this->manager)->generateSalesInvoicesForMonth(new \DateTimeImmutable()));
        self::assertSame(3, $this->rowCount('facture'));
    }
    /** @dataProvider invalidSessions */
    public function testInconsistentStripePaymentsCannotConfirmOrders(string $field, mixed $value): void
    {
        $checkout = $this->start();
        $id = $checkout->getSessionId();
        $this->stripe->pay($id);
        $this->stripe->sessions[$id][$field] = $value;
        $this->expectException(\DomainException::class);
        $this->payments->synchronize($checkout);
    }
    public static function invalidSessions(): iterable
    {
        yield 'wrong amount' => ['amount_total', 1];
        yield 'wrong currency' => ['currency', 'usd'];
        yield 'wrong mode' => ['livemode', true];
        yield 'wrong owner reference' => ['client_reference_id', str_repeat('b', 32)];
        yield 'wrong metadata' => ['metadata', ['checkout_id' => str_repeat('c', 32)]];
        yield 'untrusted redirect' => ['url', 'https://example.net/pay'];
    }
    public function testMissingConfigurationDoesNotCreateReservationsOrOrders(): void
    {
        $this->stripe->ready = false;
        try { $this->start(); self::fail('Unconfigured payment accepted'); }
        catch (\DomainException) {}
        self::assertSame(0, $this->rowCount('order_checkout'));
        self::assertSame(2, $this->rowCount('commande'));
    }

    public function testAConfirmedPaymentWinsOverACancellationRequest(): void
    {
        $checkout = $this->start();
        $this->stripe->pay($checkout->getSessionId());
        $this->payments->cancel($checkout);
        self::assertSame('paid', $checkout->getStatus());
        self::assertNotNull($checkout->getOrder());
        self::assertSame(2, $this->fixture['reseller']->usageFor($this->type)->getUsed());
    }

    public function testLostSessionIdIsRecoveredBeforeItsQuotaCanBeReleased(): void
    {
        $checkout = $this->start();
        $this->stripe->pay($checkout->getSessionId());
        (new \ReflectionProperty(OrderCheckout::class, 'sessionId'))->setValue($checkout, null);
        (new \ReflectionProperty(OrderCheckout::class, 'expiresAt'))->setValue($checkout, new \DateTimeImmutable('-1 hour'));
        $this->manager->flush();
        $this->payments->synchronize($checkout);
        self::assertSame('paid', $checkout->getStatus());
        self::assertNotNull($checkout->getOrder());
    }

    public function testRemoteAbsenceReleasesAnExpiredCreationWithNoSession(): void
    {
        $checkout = $this->start();
        $this->stripe->sessions = [];
        (new \ReflectionProperty(OrderCheckout::class, 'sessionId'))->setValue($checkout, null);
        (new \ReflectionProperty(OrderCheckout::class, 'expiresAt'))->setValue($checkout, new \DateTimeImmutable('-1 hour'));
        $this->manager->flush();
        $this->payments->synchronize($checkout);
        self::assertSame('expired', $checkout->getStatus());
        self::assertSame(3, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        self::assertSame(2, $this->rowCount('commande'));
    }

    public function testProcessingPaymentKeepsItsReservationUntilItSucceeds(): void
    {
        $checkout = $this->start();
        $id = $checkout->getSessionId();
        $this->stripe->sessions[$id]['status'] = 'complete';
        $this->stripe->sessions[$id]['payment_intent'] = 'pi_processing';
        $this->payments->synchronize($checkout);
        self::assertSame('pending', $checkout->getStatus());
        self::assertNull($checkout->getOrder());
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        $this->stripe->pay($id);
        $this->payments->synchronize($checkout);
        self::assertSame('paid', $checkout->getStatus());
        self::assertSame(2, $this->fixture['reseller']->usageFor($this->type)->getUsed());
    }

    public function testFailedAsynchronousPaymentReleasesQuotaOnlyAfterIntentCancellation(): void
    {
        $checkout = $this->start();
        $id = $checkout->getSessionId();
        $this->stripe->sessions[$id]['status'] = 'complete';
        $this->stripe->sessions[$id]['payment_intent'] = 'pi_failed';
        $this->stripe->failedIntentClosed = true;
        $this->payments->receive(['type' => 'checkout.session.async_payment_failed', 'data' => ['object' => $this->stripe->sessions[$id]]]);
        self::assertSame('expired', $checkout->getStatus());
        self::assertNull($checkout->getOrder());
        self::assertSame(3, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }

    private function loseSessionId(OrderCheckout $checkout): void
    {
        (new \ReflectionProperty(OrderCheckout::class, 'sessionId'))->setValue($checkout, null);
        (new \ReflectionProperty(OrderCheckout::class, 'sessionUrl'))->setValue($checkout, null);
        $this->manager->flush();
    }

    /** @dataProvider definitiveCreationFailures */
    public function testRejectedCreationWithNoRemoteSessionClosesTheAttemptAndReleasesQuota(string $errorClass): void
    {
        $checkout = $this->start();
        $this->loseSessionId($checkout);
        $this->stripe->sessions = [];
        $this->stripe->creationError = $errorClass::factory('Request rejected.', 400);
        $this->payments->resume($checkout);
        self::assertSame('expired', $checkout->getStatus());
        self::assertSame(3, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        self::assertSame(2, $this->rowCount('commande'));
        self::assertSame(2, $this->rowCount('facture'));
        self::assertNull($checkout->getOrder());
        $creates = $this->stripe->creates;
        $this->payments->resume($checkout);
        self::assertSame($creates, $this->stripe->creates);
    }

    public static function definitiveCreationFailures(): iterable
    {
        yield 'changed request parameters' => [\Stripe\Exception\IdempotencyException::class];
        yield 'creation validation rejected' => [\Stripe\Exception\InvalidRequestException::class];
    }

    public function testConflictRecoversAPaidSessionInsteadOfReleasingItsQuota(): void
    {
        $checkout = $this->start();
        $this->stripe->pay($checkout->getSessionId());
        $this->loseSessionId($checkout);
        $this->stripe->creationError = \Stripe\Exception\IdempotencyException::factory('Parameters changed.', 400);
        $this->payments->resume($checkout);
        self::assertSame('paid', $checkout->getStatus());
        self::assertNotNull($checkout->getOrder());
        self::assertSame(2, $this->fixture['reseller']->usageFor($this->type)->getUsed());
    }

    public function testVerificationRecoversALostSessionBeforeLocalExpiration(): void
    {
        $checkout = $this->start();
        $id = $checkout->getSessionId();
        $this->loseSessionId($checkout);
        $this->payments->synchronize($checkout);
        self::assertSame($id, $checkout->getSessionId());
        self::assertSame('pending', $checkout->getStatus());
        self::assertSame(1, $this->stripe->creates);
    }

    public function testCancellationRecoversAndExpiresASessionWithALostId(): void
    {
        $checkout = $this->start();
        $id = $checkout->getSessionId();
        $this->loseSessionId($checkout);
        $this->payments->cancel($checkout);
        self::assertSame('expired', $checkout->getStatus());
        self::assertSame('expired', $this->stripe->sessions[$id]['status']);
        self::assertSame(1, $this->stripe->creates);
        self::assertSame(3, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }

    public function testCancellationSettlesAnUnfinishedCreationThenExpiresItsSession(): void
    {
        $checkout = $this->start();
        $id = $checkout->getSessionId();
        $this->loseSessionId($checkout);
        $this->stripe->sessions = [];
        $this->payments->cancel($checkout);
        self::assertSame('expired', $checkout->getStatus());
        self::assertSame('expired', $this->stripe->sessions[$id]['status']);
        self::assertSame(3, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        self::assertSame(2, $this->rowCount('commande'));
    }

    public function testCancellationClosesAConflictingLegacyAttemptWithNoRemoteSession(): void
    {
        $checkout = $this->start();
        $this->loseSessionId($checkout);
        $this->stripe->sessions = [];
        $this->stripe->creationError = \Stripe\Exception\IdempotencyException::factory('Parameters changed.', 400);
        $this->payments->cancel($checkout);
        self::assertSame('expired', $checkout->getStatus());
        self::assertSame(3, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }

    public function testUncertainCreationAndRecoveryFailureNeverReleaseTheReservation(): void
    {
        $checkout = $this->start();
        $this->loseSessionId($checkout);
        $this->stripe->sessions = [];
        $this->stripe->creationError = \Stripe\Exception\ApiConnectionException::factory('Timeout.');
        try { $this->payments->resume($checkout); self::fail('Timeout accepted'); }
        catch (\DomainException) {}
        self::assertTrue($this->manager->isOpen());
        self::assertSame('pending', $checkout->getStatus());
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        $this->stripe->creationError = \Stripe\Exception\IdempotencyException::factory('Parameters changed.', 400);
        $this->stripe->recoveryError = \Stripe\Exception\ApiConnectionException::factory('Recovery unavailable.');
        try { $this->payments->resume($checkout); self::fail('Unverified absence accepted'); }
        catch (\Stripe\Exception\ApiConnectionException) {}
        self::assertSame('pending', $checkout->getStatus());
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }

    /** @dataProvider networkFailures */
    public function testNetworkDiagnosticsPreserveTheCurlCauseAndReservationWithoutLoggingSecrets(int $errno, string $reason): void
    {
        $secrets = ['sk_test_offlineSecret', 'pk_test_offlinePublic', 'rk_test_offlineRestricted',
            'whsec_offlineWebhook', 'cs_test_offline_secret_offline', 'pi_offline_secret_offline', 'seti_offline_secret_offline'];
        $this->stripe->creationError = \Stripe\Exception\ApiConnectionException::factory(
            "Could not connect to Stripe.\n\n(Network error [errno {$errno}]: {$reason})\n".implode(' ', $secrets).' https://proxyuser:proxypassword@proxy.example.test'
        );
        $this->logger->expects(self::once())->method('error')->with('Stripe Checkout unavailable', self::callback(function (array $context) use ($errno, $reason, $secrets): bool {
            self::assertSame($errno, $context['network_errno']);
            self::assertStringContainsString($reason, $context['transport_error']);
            self::assertSame(\Stripe\Exception\ApiConnectionException::class, $context['error_class']);
            foreach ([...$secrets, 'proxyuser', 'proxypassword'] as $secret) self::assertStringNotContainsString($secret, $context['transport_error']);
            return true;
        }));
        $orders = $this->rowCount('commande');
        $invoices = $this->rowCount('facture');
        try { $this->start(); self::fail('Uncertain payment accepted'); }
        catch (\DomainException $exception) { self::assertStringNotContainsString($reason, $exception->getMessage()); }
        $checkout = $this->manager->getRepository(OrderCheckout::class)->findOneBy([]);
        self::assertSame('pending', $checkout->getStatus());
        self::assertNull($checkout->getSessionId());
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
        self::assertSame($orders, $this->rowCount('commande'));
        self::assertSame($invoices, $this->rowCount('facture'));
    }

    public static function networkFailures(): array
    {
        return [
            [6, 'Could not resolve host: api.stripe.com'],
            [28, 'Connection timed out after 30000 milliseconds'],
            [60, 'SSL certificate problem: unable to get local issuer certificate'],
            [77, 'error setting certificate file: /vendor/stripe/ca-certificates.crt'],
        ];
    }

    public function testConcurrentStripeRequestCannotBeTreatedAsADefinitiveRejection(): void
    {
        $checkout = $this->start();
        $this->loseSessionId($checkout);
        $this->stripe->sessions = [];
        $this->stripe->creationError = \Stripe\Exception\IdempotencyException::factory('Request still running.', 400, stripeCode: 'idempotency_key_in_use');
        try { $this->payments->resume($checkout); self::fail('In-flight creation accepted'); }
        catch (\DomainException) {}
        self::assertSame('pending', $checkout->getStatus());
        self::assertSame(1, $this->availability->getRemainingChapelets($this->fixture['reseller'], $this->type));
    }
}

