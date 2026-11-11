<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // Session handling may mark a response as private later in the event chain.
        // Run after it so registration pages always stay out of browser and proxy caches.
        return [KernelEvents::RESPONSE => ['onResponse', -1100]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();
        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Tour positions can also be requested from a panel opened on another page.
        // The browser still requires the user's location permission.
        $headers->set('Permissions-Policy', 'camera=(), geolocation=(self), microphone=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        // Embedded payment frames and wallet popups are allowed only on the active payment page.
        if ($request->attributes->getBoolean('_stripe_embedded')) {
            $headers->set('Permissions-Policy', 'camera=(), geolocation=(self), microphone=(), payment=(self "https://js.stripe.com" "https://checkout.stripe.com"), usb=()');
            $headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        }

        if (str_starts_with($request->getPathInfo(), '/register')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
    }
}
