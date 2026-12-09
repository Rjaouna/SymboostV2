<?php

namespace App\Tests\Service;

use App\Service\StripeCheckoutGateway;
use App\Entity\{OrderCheckout, SimType, User};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class StripeCheckoutGatewayTest extends TestCase
{
    private function gateway(string $key = 'rk_test_offline', string $secret = 'whsec_offline', string $url = 'http://127.0.0.1:8000', bool $live = false): StripeCheckoutGateway
    {
        return new StripeCheckoutGateway($key, $secret, $url, $live, $this->createMock(UrlGeneratorInterface::class));
    }
    public function testSandboxKeyAndLocalUrlAreAccepted(): void { $this->gateway()->assertReady(); $this->addToAssertionCount(1); }
    /** @dataProvider unsafeConfigurations */
    public function testUnsafeConfigurationsAreRejected(string $key, string $url, bool $live): void
    {
        $this->expectException(\DomainException::class);
        $this->gateway(key: $key, url: $url, live: $live)->assertReady();
    }
    public static function unsafeConfigurations(): iterable
    {
        yield 'missing key' => ['', 'http://127.0.0.1:8000', false];
        yield 'live key in sandbox' => ['sk_live_offline', 'https://sym-boost.com', false];
        yield 'test key in live mode' => ['sk_test_offline', 'https://sym-boost.com', true];
        yield 'public http' => ['rk_test_offline', 'http://sym-boost.com', false];
        yield 'live http' => ['rk_live_offline', 'http://localhost:8000', true];
    }
    public function testValidSignatureIsVerifiedOnTheOriginalRequestBytes(): void
    {
        $body = '{"id":"evt_offline","object":"event","type":"checkout.session.completed"}';
        $time = time();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, 'whsec_offline');
        self::assertSame('evt_offline', $this->gateway()->event($body, $signature)['id']);
        $this->expectException(\Stripe\Exception\SignatureVerificationException::class);
        $this->gateway()->event($body.' ', $signature);
    }
    public function testStaleWebhookCannotBeReplayed(): void
    {
        $body = '{"id":"evt_offline","object":"event"}';
        $time = time() - 600;
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, 'whsec_offline');
        $this->expectException(\Stripe\Exception\SignatureVerificationException::class);
        $this->gateway()->event($body, $signature);
    }

    public function testEmbeddedAndLegacyCreationUseTheirOwnStableParameters(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/paiement/offline');
        $gateway = new StripeCheckoutGateway('sk_test_offline', 'whsec_offline', 'https://symboost.test', false, $urls, 'pk_test_offline');
        $previous = \Stripe\ApiRequestor::httpClient();
        $client = $this->createMock(\Stripe\HttpClient\ClientInterface::class);
        $calls = [];
        $client->expects(self::exactly(6))->method('request')->willReturnCallback(function ($method, $url, $headers, $parameters) use (&$calls): array {
            self::assertSame('post', $method);
            self::assertSame('https://api.stripe.com/v1/checkout/sessions', $url);
            $calls[] = ['headers' => $headers, 'parameters' => $parameters];
            return ['{"id":"cs_test_offline","object":"checkout.session"}', 200, []];
        });
        \Stripe\ApiRequestor::setHttpClient($client);
        $line = ['type' => (new SimType())->setNom('SIM test'), 'quantity' => 2, 'cardsPerBundle' => 5, 'unitPriceCents' => 200,
            'baseUnitPriceCents' => 200, 'discountBasisPoints' => 0, 'totalCents' => 2000];
        try {
            $legacy = new OrderCheckout(new User(), str_repeat('a', 32), [$line], false);
            $embedded = new OrderCheckout(new User(), str_repeat('b', 32), [$line], false, 'embedded_page');
            $payer = (new User())->setEmail('revendeur@example.test');
            $card = new OrderCheckout($payer, str_repeat('c', 32), [$line], false, 'embedded_card');
            $gateway->create($legacy);
            $gateway->create($embedded);
            $gateway->create($card);
            $payer->setEmail('adresse-modifiee@example.test');
            $gateway->create($card);
            $compact = new OrderCheckout($payer, str_repeat('d', 32), [$line], false, 'elements_card');
            $gateway->create($compact);
            $payer->setEmail('adresse-suivante@example.test');
            $gateway->create($compact);
        } finally { \Stripe\ApiRequestor::setHttpClient($previous); }
        $old = $calls[0]['parameters']; $new = $calls[1]['parameters'];
        self::assertArrayNotHasKey('ui_mode', $old);
        self::assertSame('https://symboost.test/paiement/offline', $old['success_url']);
        self::assertSame($old['success_url'], $old['cancel_url']);
        self::assertSame('embedded_page', $new['ui_mode']);
        self::assertSame('if_required', $new['redirect_on_completion']);
        self::assertSame($old['success_url'], $new['return_url']);
        self::assertArrayNotHasKey('success_url', $new);
        self::assertArrayNotHasKey('cancel_url', $new);
        self::assertSame(2000, $new['line_items'][0]['price_data']['unit_amount']);
        self::assertSame($old['line_items'], $new['line_items']);
        self::assertContains('Idempotency-Key: symboost-checkout-'.$legacy->getId(), $calls[0]['headers']);
        self::assertContains('Idempotency-Key: symboost-checkout-'.$embedded->getId(), $calls[1]['headers']);
        self::assertArrayNotHasKey('payment_method_types', $new);
        self::assertArrayNotHasKey('allowed_payment_method_types', $new);
        self::assertArrayNotHasKey('wallet_options', $new);
        self::assertArrayNotHasKey('customer_email', $old);
        self::assertArrayNotHasKey('customer_email', $new);
        self::assertSame('revendeur@example.test', $calls[2]['parameters']['customer_email']);
        self::assertSame($calls[2]['parameters'], $calls[3]['parameters']);
        self::assertSame(['card'], $calls[2]['parameters']['allowed_payment_method_types']);
        self::assertArrayNotHasKey('payment_method_types', $calls[2]['parameters']);
        self::assertSame(['link' => ['display' => 'never']], $calls[2]['parameters']['wallet_options']);
        self::assertSame('embedded_page', $calls[2]['parameters']['ui_mode']);
        self::assertSame($new['line_items'], $calls[2]['parameters']['line_items']);
        self::assertContains('Idempotency-Key: symboost-checkout-'.$card->getId(), $calls[2]['headers']);
        self::assertContains('Idempotency-Key: symboost-checkout-'.$card->getId(), $calls[3]['headers']);
        $elements = $calls[4]['parameters'];
        self::assertSame('elements', $elements['ui_mode']);
        self::assertSame('adresse-modifiee@example.test', $elements['customer_email']);
        self::assertSame(['card'], $elements['allowed_payment_method_types']);
        self::assertArrayNotHasKey('branding_settings', $elements);
        self::assertArrayNotHasKey('wallet_options', $elements);
        self::assertArrayNotHasKey('redirect_on_completion', $elements);
        self::assertArrayNotHasKey('success_url', $elements);
        self::assertSame($calls[4]['parameters'], $calls[5]['parameters']);
        self::assertSame($old['line_items'], $elements['line_items']);
        self::assertContains('Idempotency-Key: symboost-checkout-'.$compact->getId(), $calls[5]['headers']);
    }

    public function testPublishableKeyMustMatchTheSelectedMode(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        self::assertSame('pk_test_offline', (new StripeCheckoutGateway('sk_test_offline', '', 'https://symboost.test', false, $urls, 'pk_test_offline'))->getPublishableKey());
        $this->expectException(\DomainException::class);
        (new StripeCheckoutGateway('sk_test_offline', '', 'https://symboost.test', false, $urls, 'pk_live_offline'))->getPublishableKey();
    }
}
