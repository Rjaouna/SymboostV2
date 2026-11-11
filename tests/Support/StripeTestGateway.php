<?php

namespace App\Tests\Support;

use App\Entity\OrderCheckout;
use App\Service\StripeCheckoutGateway;

/** Offline Stripe double; never contacts Stripe or accepts real credentials. */
final class StripeTestGateway extends StripeCheckoutGateway
{
    public array $sessions = [];
    public int $creates = 0;
    public bool $ready = true;
    public bool $failedIntentClosed = false;
    public ?\Stripe\Exception\ApiErrorException $creationError = null;
    public ?\Stripe\Exception\ApiErrorException $recoveryError = null;
    public function __construct(private readonly bool $autoPay = false) {}
    public function isLiveMode(): bool { return false; }
    public function assertReady(): void { if (!$this->ready) throw new \DomainException('Paiement indisponible.'); }
    public function getPublishableKey(): string { return 'pk_test_offline'; }
    public function create(OrderCheckout $checkout): array
    {
        ++$this->creates;
        if ($this->creationError !== null) throw $this->creationError;
        $id = 'cs_test_'.$checkout->getId();
        return $this->sessions[$id] ??= [
            'id' => $id, 'url' => $this->autoPay || $checkout->isEmbedded() ? null : 'https://checkout.stripe.com/c/pay/'.$id,
            'ui_mode' => $checkout->usesElements() ? 'elements' : ($checkout->isEmbedded() ? 'embedded_page' : 'hosted_page'), 'client_secret' => $checkout->isEmbedded() ? $id.'_secret_offline' : null,
            'customer_email' => $checkout->getCustomerEmail(),
            'client_reference_id' => $checkout->getId(), 'metadata' => ['checkout_id' => $checkout->getId()],
            'amount_total' => $checkout->getAmountCents(), 'currency' => 'eur', 'livemode' => false, 'mode' => 'payment',
            'payment_status' => $this->autoPay ? 'paid' : 'unpaid', 'status' => $this->autoPay ? 'complete' : 'open',
            'payment_intent' => $this->autoPay ? 'pi_'.$checkout->getId() : null,
        ];
    }
    public function retrieve(string $id): array { return $this->sessions[$id]; }
    public function closeFailedIntent(string $id): bool { return $this->failedIntentClosed; }
    public function recover(OrderCheckout $checkout): ?array
    {
        if ($this->recoveryError !== null) throw $this->recoveryError;
        foreach ($this->sessions as $session) if ($session['client_reference_id'] === $checkout->getId()) return $session;
        return null;
    }
    public function event(string $body, string $signature): array { return \Stripe\Webhook::constructEvent($body, $signature, 'whsec_offline')->toArray(); }
    public function cancel(string $id): array { $this->sessions[$id]['status'] = 'expired'; $this->sessions[$id]['url'] = null; return $this->sessions[$id]; }
    public function pay(string $id): array
    {
        $this->sessions[$id]['payment_status'] = 'paid';
        $this->sessions[$id]['status'] = 'complete';
        $this->sessions[$id]['payment_intent'] = 'pi_'.$id;
        $this->sessions[$id]['url'] = null;
        return $this->sessions[$id];
    }
}
