<?php

namespace App\Controller;

use App\Entity\{OrderCheckout, User};
use App\Service\{OrderCheckoutService, StripeCheckoutGateway};
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class OrderCheckoutController extends AbstractController
{
    #[Route('/paiement/{id}', name: 'reseller_checkout_status', requirements: ['id' => '[a-f0-9]{32}'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function status(string $id, Request $request, EntityManagerInterface $manager, OrderCheckoutService $payments): Response
    {
        $checkout = $this->owned($id, $manager);
        $error = null;
        try { $payments->synchronize($checkout); }
        catch (\Stripe\Exception\ApiErrorException|\DomainException) { $error = 'La vérification du paiement est temporairement indisponible. Actualisez cette page dans un instant.'; }
        $request->attributes->set('_stripe_embedded', $checkout->isEmbedded() && $checkout->getStatus() === 'pending');
        $response = $this->render('checkout/status.html.twig', ['checkout' => $checkout, 'payment_error' => $error, 'hide_network_news' => $checkout->getStatus() === 'pending']);
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }

    #[Route('/paiement/{id}/session', name: 'reseller_checkout_session', requirements: ['id' => '[a-f0-9]{32}'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function session(string $id, Request $request, EntityManagerInterface $manager, OrderCheckoutService $payments): Response
    {
        $checkout = $this->owned($id, $manager);
        if (!$this->isCsrfTokenValid('embedded_checkout_'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException('Le formulaire a expiré.');
        try { $response = $this->json($payments->embeddedSession($checkout)); }
        catch (\Stripe\Exception\ApiErrorException|\DomainException) {
            $response = $this->json(['message' => 'Le formulaire de paiement est temporairement indisponible. Votre réservation est conservée. Réessayez dans un instant.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }

    #[Route('/paiement/{id}/annuler', name: 'reseller_checkout_cancel', requirements: ['id' => '[a-f0-9]{32}'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function cancel(string $id, Request $request, EntityManagerInterface $manager, OrderCheckoutService $payments): Response
    {
        $checkout = $this->owned($id, $manager);
        if (!$this->isCsrfTokenValid('cancel_checkout_'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException('Le formulaire a expiré.');
        try { $payments->cancel($checkout); }
        catch (\Stripe\Exception\ApiErrorException|\DomainException) { $this->addFlash('warning', 'Le paiement doit encore être vérifié. La réservation reste conservée ; réessayez dans un instant.'); }
        return $this->redirectToRoute('reseller_checkout_status', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/paiement/{id}/reprendre', name: 'reseller_checkout_resume', requirements: ['id' => '[a-f0-9]{32}'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function resume(string $id, Request $request, EntityManagerInterface $manager, OrderCheckoutService $payments): Response
    {
        $checkout = $this->owned($id, $manager);
        if (!$this->isCsrfTokenValid('resume_checkout_'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException('Le formulaire a expiré.');
        try {
            $checkout = $checkout->usesElements() && $checkout->getCustomerEmail() !== null ? $payments->resume($checkout) : $payments->useCardOnly($checkout);
        } catch (\Stripe\Exception\ApiErrorException|\DomainException) { $this->addFlash('warning', 'Le paiement est temporairement indisponible. Votre réservation est conservée.'); }
        return $this->redirectToRoute('reseller_checkout_status', ['id' => $checkout->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/stripe/webhook', name: 'stripe_webhook', methods: ['POST'])]
    public function webhook(Request $request, StripeCheckoutGateway $stripe, OrderCheckoutService $payments, LoggerInterface $logger): Response
    {
        try { $event = $stripe->event($request->getContent(), $request->headers->get('Stripe-Signature', '')); }
        catch (\UnexpectedValueException|\Stripe\Exception\SignatureVerificationException) { return new Response('Invalid signature', 400); }
        catch (\DomainException) { return new Response('Webhook unavailable', 503); }
        try { $payments->receive($event); }
        catch (\Throwable $exception) {
            $logger->error('Stripe event could not be applied', ['event_id' => $event['id'] ?? null, 'exception_class' => $exception::class]);
            return new Response('Retry later', 500);
        }
        return new Response('', 200);
    }

    private function owned(string $id, EntityManagerInterface $manager): OrderCheckout
    {
        $checkout = $manager->find(OrderCheckout::class, $id);
        $user = $this->getUser();
        if (!$checkout || !$user instanceof User || $checkout->getUser()->getId() !== $user->getId()) throw $this->createNotFoundException();
        return $checkout;
    }
}
