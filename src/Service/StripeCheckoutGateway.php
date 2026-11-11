<?php

namespace App\Service;

use App\Entity\OrderCheckout;
use Stripe\{StripeClient, Webhook};
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class StripeCheckoutGateway
{
    public function __construct(private readonly string $secretKey, private readonly string $webhookSecret,
        private readonly string $publicUrl, private readonly bool $liveMode, private readonly UrlGeneratorInterface $urls,
        private readonly string $publishableKey = '') {}

    public function isLiveMode(): bool { return $this->liveMode; }
    public function getPublishableKey(): string
    {
        $mode = $this->liveMode ? 'live' : 'test';
        if (!preg_match('/^pk_'.$mode.'_[A-Za-z0-9]+$/D', $this->publishableKey)) throw new \DomainException('Le paiement intégré doit être configuré. Contactez votre distributeur.');
        return $this->publishableKey;
    }
    public function assertReady(): void
    {
        $mode = $this->liveMode ? 'live' : 'test';
        if (!preg_match('/^(?:sk|rk)_'.$mode.'_[A-Za-z0-9]+$/D', $this->secretKey)) throw new \DomainException('Le paiement par carte est momentanément indisponible. Contactez votre distributeur.');
        $url = parse_url($this->publicUrl);
        if (!$url || empty($url['host']) || !in_array($url['scheme'] ?? '', ['https', 'http'], true)
            || (($url['scheme'] ?? '') !== 'https' && ($this->liveMode || !in_array($url['host'], ['127.0.0.1', 'localhost'], true)))) {
            throw new \DomainException('L’adresse de retour du paiement doit être configurée.');
        }
    }
    public function create(OrderCheckout $checkout): array
    {
        $this->assertReady();
        $callback = rtrim($this->publicUrl, '/').$this->urls->generate('reseller_checkout_status', ['id' => $checkout->getId()]);
        // Keep the exact original request for legacy hosted attempts: its idempotency key is unchanged.
        $parameters = [
            'mode' => 'payment', 'locale' => 'fr',
            'client_reference_id' => $checkout->getId(), 'metadata' => ['checkout_id' => $checkout->getId()],
            'success_url' => $callback, 'cancel_url' => $callback,
            'expires_at' => $checkout->getExpiresAt()->getTimestamp(),
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'eur', 'unit_amount' => $checkout->getAmountCents(),
                'product_data' => ['name' => 'Commande de cartes SIM · SYM Boost']]]],
        ];
        if ($checkout->isEmbedded()) {
            $this->getPublishableKey();
            unset($parameters['success_url'], $parameters['cancel_url']);
            $parameters += ['ui_mode' => $checkout->usesElements() ? 'elements' : 'embedded_page', 'return_url' => $callback];
            if (!$checkout->usesElements()) $parameters += ['redirect_on_completion' => 'if_required', 'branding_settings' => ['button_color' => '#c51b2d']];
        }
        if ($checkout->isCardOnly()) {
            $parameters['allowed_payment_method_types'] = ['card'];
            if (!$checkout->usesElements()) $parameters['wallet_options'] = ['link' => ['display' => 'never']];
            if ($checkout->getCustomerEmail() !== null) $parameters['customer_email'] = $checkout->getCustomerEmail();
        }
        $session = $this->client()->checkout->sessions->create($parameters, ['idempotency_key' => 'symboost-checkout-'.$checkout->getId()]);
        return $session->toArray();
    }
    public function retrieve(string $id): array { return $this->client()->checkout->sessions->retrieve($id)->toArray(); }
    public function recover(OrderCheckout $checkout): ?array
    {
        $sessions = $this->client()->checkout->sessions->all(['created' => ['gte' => $checkout->getCreatedAt()->getTimestamp() - 60, 'lte' => $checkout->getExpiresAt()->getTimestamp() + 60], 'limit' => 100]);
        foreach ($sessions->autoPagingIterator() as $session) {
            if ($session->client_reference_id === $checkout->getId()) return $session->toArray();
        }
        return null;
    }
    public function cancel(string $id): array { return $this->client()->checkout->sessions->expire($id)->toArray(); }
    /** Only a failed/cancelled intent can release a completed asynchronous checkout. Processing payments remain reserved. */
    public function closeFailedIntent(string $id): bool
    {
        $client = $this->client();
        $intent = $client->paymentIntents->retrieve($id);
        if ($intent->status === 'requires_payment_method') {
            try { $intent = $client->paymentIntents->cancel($id); }
            catch (\Stripe\Exception\InvalidRequestException) { $intent = $client->paymentIntents->retrieve($id); }
        }
        return $intent->status === 'canceled';
    }
    public function event(string $body, string $signature): array
    {
        if ($this->webhookSecret === '') throw new \DomainException('Webhook Stripe non configuré.');
        return Webhook::constructEvent($body, $signature, $this->webhookSecret)->toArray();
    }
    private function client(): StripeClient { $this->assertReady(); return new StripeClient($this->secretKey); }
}
