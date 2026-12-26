<?php

namespace App\Service;

use App\Entity\{Facture, OrderCheckout, SimType, User};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final class OrderCheckoutService
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly StripeCheckoutGateway $stripe,
        private readonly SimOrderAvailability $availability, private readonly ResellerOrderCart $cart,
        private readonly ResellerOrderService $orders, private readonly InvoiceService $invoices,
        private readonly InvoiceNumberingService $numbering, private readonly LoggerInterface $logger) {}

    public function pendingFor(User $user): array
    {
        if ($user->getId() === null) return [];
        return $this->manager->getRepository(OrderCheckout::class)->findBy(['user' => $user, 'status' => 'pending'], ['createdAt' => 'DESC'], 20);
    }

    public function start(User $user, array $input, string $draft, array $quote, ?array $expectedShipping = null): OrderCheckout
    {
        return $this->begin($user, $input, $draft, $quote, $expectedShipping);
    }

    private function begin(User $user, array $input, string $draft, array $quote, ?array $expectedShipping = null, ?OrderCheckout $replacementSource = null): OrderCheckout
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $draft)) throw new \DomainException('La confirmation de commande est invalide.');
        $checkout = $this->manager->wrapInTransaction(function () use ($user, $input, $draft, $quote, $expectedShipping, $replacementSource): OrderCheckout {
            $lock = new SimQuotaLock($this->manager);
            $lock->user($user);
            $this->availability->resetReservations($user);
            $existing = $this->manager->getRepository(OrderCheckout::class)->findOneBy(['draft' => $draft]);
            if ($existing !== null) {
                if ($existing->getUser()->getId() !== $user->getId()) throw new \DomainException('Cette confirmation ne vous appartient pas.');
                if ($expectedShipping !== null && !$this->shippingMatches($existing->getShippingAddressSnapshot(), $expectedShipping)) throw new \DomainException('Un paiement existe déjà avec une autre adresse. Reprenez-le ou annulez-le avant de créer une nouvelle commande.');
                return $existing;
            }
            if ($user->getType() !== 'Revendeur' || !$user->isVerified() || !$user->getCodeClient()) throw new \DomainException('Votre compte revendeur n’est pas activé.');
            $options = [];
            foreach ($this->manager->createQueryBuilder()->select('t')->from(SimType::class, 't')->orderBy('t.id', 'ASC')->getQuery()->getResult() as $type) {
                $lock->type($type);
                $options[] = $this->availability->option($user, $type);
            }
            $lines = $this->cart->select($input, $options);
            // A replacement keeps the destination already confirmed for the source,
            // including an unknown destination on a historical payment attempt.
            $shipping = $replacementSource !== null ? $replacementSource->getShippingAddressSnapshot()
                : (new ShippingAddressBook($this->manager))->resolve($user, $input['shippingAddress'] ?? null);
            if ($expectedShipping !== null && !$this->shippingMatches($shipping, $expectedShipping)) throw new \DomainException('L’adresse de livraison a changé. Vérifiez à nouveau le récapitulatif avant de confirmer.');
            if ($this->cart->quote($lines) !== $quote) throw new \DomainException('Les tarifs ou la réduction ont changé. Vérifiez à nouveau le récapitulatif avant de confirmer.');
            $amount = array_sum(array_map(static fn (array $line): int =>
                $line['totalCents'] + intdiv($line['totalCents'] + 2, 5), $lines));
            if ($amount > 0) {
                if ($amount < 50 || $amount > 99999999) throw new \DomainException('Le total payable par carte doit être compris entre 0,50 € et 999 999,99 €.');
                $this->stripe->assertReady();
                $this->stripe->getPublishableKey();
            }
            $checkout = new OrderCheckout($user, $draft, $lines, $this->stripe->isLiveMode(), 'elements_card', $shipping);
            $this->manager->persist($checkout);
            if ($amount === 0) $this->fulfil($checkout, null);
            return $checkout;
        });
        $this->availability->resetReservations($user);
        return $this->resume($checkout);
    }

    private function shippingMatches(?array $saved, array $confirmed): bool
    {
        if ($saved === null) return false;
        // MySQL JSON storage may reorder object keys, without changing the address.
        ksort($saved); ksort($confirmed);
        return $saved === $confirmed;
    }

    public function resume(OrderCheckout $checkout): OrderCheckout
    {
        if ($checkout->getStatus() !== 'pending') return $checkout;
        // Serialize creation and cancellation for this account. A late retry must
        // not create a payable session after a missing attempt has been closed.
        return $this->manager->getConnection()->transactional(function () use ($checkout): OrderCheckout {
            (new SimQuotaLock($this->manager))->user($checkout->getUser());
            $this->manager->refresh($checkout, LockMode::PESSIMISTIC_WRITE);
            if ($checkout->getStatus() !== 'pending') return $checkout;
            return $this->resumeLocked($checkout);
        });
    }

    private function resumeLocked(OrderCheckout $checkout): OrderCheckout
    {
        try {
            if ($checkout->getSessionId() !== null) return $this->synchronize($checkout);
            if ($checkout->getExpiresAt()->getTimestamp() <= time()) return $this->synchronize($checkout);
            return $this->apply($checkout, $this->stripe->create($checkout));
        } catch (\Stripe\Exception\ApiErrorException $exception) {
            $this->logger->error('Stripe Checkout unavailable', ['checkout' => $checkout->getId(), 'stripe_code' => $exception->getStripeCode(),
                'error_class' => $exception::class, 'http_status' => $exception->getHttpStatus(), 'request_id' => $exception->getRequestId()]
                + $this->networkFailureDetails($exception));
            // A definitive rejection is different from a timeout: first recover any
            // session created by the original request, then close only a missing one.
            if ($exception->getHttpStatus() === 400 && $exception->getStripeCode() !== 'idempotency_key_in_use'
                && ($exception instanceof \Stripe\Exception\IdempotencyException
                || $exception instanceof \Stripe\Exception\InvalidRequestException)) {
                $session = $this->stripe->recover($checkout);
                if ($session !== null) return $this->apply($checkout, $session);
                return $this->expireMissingSession($checkout);
            }
            throw new \DomainException('Le paiement n’a pas pu être démarré. Réessayez depuis cette commande ; votre réservation est conservée.');
        }
    }

    private function networkFailureDetails(\Stripe\Exception\ApiErrorException $exception): array
    {
        if (!$exception instanceof \Stripe\Exception\ApiConnectionException) return [];
        // Keep cURL's actual failure without putting credentials or client secrets in logs.
        $message = preg_replace('/(?:(?:sk|pk|rk)_(?:test|live)_|whsec_|cs_(?:test|live)_|(?:pi|seti)_[A-Za-z0-9]+_secret_)[A-Za-z0-9_]+/', '[REDACTED]', $exception->getMessage());
        $message = preg_replace('#(https?://)[^\s/@]+:[^\s/@]+@#i', '$1[REDACTED]@', $message);
        preg_match('/Network error \[errno ([0-9]+)\]/', $message, $matches);
        return ['network_errno' => isset($matches[1]) ? (int) $matches[1] : null, 'transport_error' => substr($message, 0, 2000)];
    }

    public function synchronize(OrderCheckout $checkout): OrderCheckout
    {
        if ($checkout->getStatus() === 'paid' || $checkout->getStatus() === 'expired') return $checkout;
        if ($checkout->getSessionId() === null) {
            $session = $this->stripe->recover($checkout);
            if ($session !== null) return $this->apply($checkout, $session);
            if ($checkout->getExpiresAt()->getTimestamp() > time() - 300) return $checkout;
            // Stripe's complete list confirms that no session was created after an uncertain network failure.
            return $this->expireMissingSession($checkout);
        }
        return $this->apply($checkout, $this->stripe->retrieve($checkout->getSessionId()));
    }

    /** The short-lived client secret is read from Stripe, never stored or included in page HTML. */
    public function embeddedSession(OrderCheckout $checkout): array
    {
        if (!$checkout->isEmbedded()) throw new \DomainException('Ce paiement utilise la page Stripe hébergée.');
        if ($checkout->getStatus() !== 'pending') return ['status' => $checkout->getStatus()];
        if ($checkout->getSessionId() === null) throw new \DomainException('Reprenez cette tentative avant d’afficher le paiement.');
        $session = $this->stripe->retrieve($checkout->getSessionId());
        $this->apply($checkout, $session);
        if ($checkout->getStatus() !== 'pending') return ['status' => $checkout->getStatus()];
        if (($session['status'] ?? '') === 'complete') return ['status' => 'processing'];
        $secret = $session['client_secret'] ?? null;
        if (($session['status'] ?? '') !== 'open' || ($session['ui_mode'] ?? '') !== ($checkout->usesElements() ? 'elements' : 'embedded_page')
            || !is_string($secret) || !str_starts_with($secret, $checkout->getSessionId().'_secret_')) {
            throw new \DomainException('Le formulaire de paiement est temporairement indisponible.');
        }
        $payload = ['status' => 'pending', 'clientSecret' => $secret, 'publishableKey' => $this->stripe->getPublishableKey()];
        if ($checkout->usesElements()) $payload += ['integration' => 'elements', 'amountCents' => $checkout->getAmountCents(), 'currency' => 'eur', 'customerEmail' => $checkout->getCustomerEmail()];
        return $payload;
    }

    /** Replace an explicitly resumed legacy attempt only after Stripe has closed it. */
    public function useCardOnly(OrderCheckout $checkout): OrderCheckout
    {
        return $this->manager->getConnection()->transactional(function () use ($checkout): OrderCheckout {
            (new SimQuotaLock($this->manager))->user($checkout->getUser());
            $this->manager->refresh($checkout, LockMode::PESSIMISTIC_WRITE);
            $draft = substr(hash('sha256', 'compact-card-'.$checkout->getId()), 0, 32);
            $existing = $this->manager->getRepository(OrderCheckout::class)->findOneBy(['draft' => $draft, 'user' => $checkout->getUser()]);
            if ($existing) return $this->resume($existing);
            if (($checkout->usesElements() && $checkout->getCustomerEmail() !== null) || $checkout->getStatus() !== 'pending') return $checkout;
            $this->stripe->assertReady();
            $this->stripe->getPublishableKey();
            $this->cancel($checkout);
            // Paid or asynchronous processing must never be replaced by another payable session.
            if ($checkout->getStatus() !== 'expired') return $checkout;
            $lines = array_map(static fn ($item): array => $item->line(), $checkout->getItems()->toArray());
            return $this->begin($checkout->getUser(), ['quantities' => $checkout->getQuantities()], $draft, $this->cart->quote($lines), replacementSource: $checkout);
        });
    }

    public function cancel(OrderCheckout $checkout): OrderCheckout
    {
        if ($checkout->getStatus() !== 'pending') return $checkout;
        if ($checkout->getSessionId() === null) {
            $this->synchronize($checkout);
            if ($checkout->getStatus() !== 'pending') return $checkout;
            // Replay the same idempotent request to settle a lost response before
            // expiring its session. Never free quota on an uncertain network error.
            if ($checkout->getSessionId() === null) $this->resume($checkout);
            if ($checkout->getStatus() !== 'pending' || $checkout->getSessionId() === null) return $checkout;
        }
        $session = $this->stripe->retrieve($checkout->getSessionId());
        if (($session['status'] ?? '') === 'open') {
            try { $session = $this->stripe->cancel($checkout->getSessionId()); }
            catch (\Stripe\Exception\InvalidRequestException) { $session = $this->stripe->retrieve($checkout->getSessionId()); }
        }
        return $this->apply($checkout, $session);
    }

    private function expireMissingSession(OrderCheckout $checkout): OrderCheckout
    {
        $this->manager->wrapInTransaction(function () use ($checkout): void {
            (new SimQuotaLock($this->manager))->user($checkout->getUser());
            $this->manager->refresh($checkout, LockMode::PESSIMISTIC_WRITE);
            if ($checkout->getSessionId() === null) $checkout->expire();
        });
        $this->availability->resetReservations($checkout->getUser());
        // A concurrent response or webhook may have attached a session meanwhile.
        if ($checkout->getStatus() === 'pending' && $checkout->getSessionId() !== null) return $this->synchronize($checkout);
        return $checkout;
    }

    public function receive(array $event): void
    {
        if (!in_array($event['type'] ?? '', ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired'], true)) return;
        $data = $event['data']['object'] ?? [];
        $id = $data['metadata']['checkout_id'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D', $id)) return;
        $checkout = $this->manager->find(OrderCheckout::class, $id);
        if (!$checkout) throw new \DomainException('Paiement inconnu.');
        $sessionId = $data['id'] ?? '';
        if (!is_string($sessionId) || !str_starts_with($sessionId, 'cs_')) throw new \DomainException('Session Stripe invalide.');
        // A signed notification triggers a fresh API read; stale/out-of-order notifications cannot reverse payment.
        $this->apply($checkout, $this->stripe->retrieve($sessionId));
    }

    private function apply(OrderCheckout $checkout, array $session): OrderCheckout
    {
        $this->validate($checkout, $session);
        $failed = ($session['status'] ?? '') === 'complete' && ($session['payment_status'] ?? '') === 'unpaid'
            && is_string($session['payment_intent'] ?? null) && $this->stripe->closeFailedIntent($session['payment_intent']);
        $result = $this->manager->wrapInTransaction(function () use ($checkout, $session, $failed): OrderCheckout {
            (new SimQuotaLock($this->manager))->user($checkout->getUser());
            $this->manager->refresh($checkout, LockMode::PESSIMISTIC_WRITE);
            $checkout->attachSession($session['id'], $session['url'] ?? null);
            if ($checkout->getStatus() === 'paid') return $checkout;
            if (($session['payment_status'] ?? '') === 'paid') {
                $this->fulfil($checkout, is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null);
            } elseif (($session['status'] ?? '') === 'expired' || $failed) $checkout->expire();
            return $checkout;
        });
        $this->availability->resetReservations($checkout->getUser());
        return $result;
    }

    private function validate(OrderCheckout $checkout, array $session): void
    {
        if (($session['client_reference_id'] ?? null) !== $checkout->getId() || ($session['metadata']['checkout_id'] ?? null) !== $checkout->getId()
            || ($session['amount_total'] ?? null) !== $checkout->getAmountCents() || ($session['currency'] ?? '') !== 'eur'
            || ($session['livemode'] ?? null) !== $checkout->isLiveMode() || ($session['mode'] ?? '') !== 'payment'
            || !is_string($session['id'] ?? null) || !str_starts_with($session['id'], 'cs_')) throw new \DomainException('Les informations du paiement Stripe ne correspondent pas à la commande.');
        if (($session['payment_status'] ?? '') === 'paid' && (($session['status'] ?? '') !== 'complete' || !is_string($session['payment_intent'] ?? null))) throw new \DomainException('Confirmation Stripe incomplète.');
        if (isset($session['url']) && (parse_url($session['url'], PHP_URL_SCHEME) !== 'https' || parse_url($session['url'], PHP_URL_HOST) !== 'checkout.stripe.com')) throw new \DomainException('Adresse de paiement Stripe invalide.');
    }

    private function fulfil(OrderCheckout $checkout, ?string $intent): void
    {
        if ($checkout->getOrder() !== null) return;
        $order = $this->orders->confirmCheckout($checkout);
        $invoice = (new Facture())->setClient($checkout->getUser())->setType('FAC')->setStatutPaiement('Payé')
            ->setModePaiement($checkout->getAmountCents() === 0 ? 'Sans paiement' : 'CB')->setPaiementAt(new \DateTimeImmutable());
        $this->invoices->addSalesOrders($invoice, [$order]);
        $this->numbering->assignNumber($invoice);
        $this->manager->persist($invoice);
        $order->setFactured(true);
        $checkout->confirm($order, $invoice, $intent);
    }
}
