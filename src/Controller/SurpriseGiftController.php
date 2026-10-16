<?php

namespace App\Controller;

use App\Entity\SurpriseAppearance;
use App\Entity\SurpriseWin;
use App\Entity\User;
use App\Service\SurpriseGiftService;
use Doctrine\DBAL\Exception\RetryableException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/api/cadeaux', name: 'surprise_gift_')]
final class SurpriseGiftController extends AbstractController
{
    public function __construct(
        private readonly SurpriseGiftService $gifts,
        private readonly LoggerInterface $logger,
        #[Autowire('%surprise_gifts_enabled%')] private readonly bool $enabled,
    ) {}

    #[Route('/disponible', name: 'available', methods: ['GET'])]
    public function available(): JsonResponse
    {
        $user = $this->reseller();
        $appearance = $this->enabled ? $this->gifts->available($user) : null;
        return $this->reply(['success' => true, 'serverNow' => $this->gifts->now()->format(DATE_ATOM), 'gift' => $appearance ? $this->appearanceData($appearance) : null]);
    }

    #[Route('/{id}/reclamer', name: 'claim', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function claim(Request $request, int $id): JsonResponse
    {
        $user = $this->reseller();
        if (!$this->isCsrfTokenValid('surprise_claim', $request->headers->get('X-CSRF-TOKEN', ''))) {
            return $this->reply(['success' => false, 'message' => 'Votre session a expiré. Actualisez la page avant de réessayer.'], 403);
        }
        if (!$this->enabled) { return $this->reply(['success' => false, 'message' => 'Les cadeaux surprises sont temporairement indisponibles.'], 409); }
        try {
            $win = $this->gifts->claim($user, $id);
            return $this->reply(['success' => true, 'win' => $this->winData($win)]);
        } catch (\DomainException $error) {
            return $this->reply(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (RetryableException) {
            return $this->reply(['success' => false, 'retryable' => true, 'message' => 'Une autre attribution est en cours. Réessayez dans un instant.'], 503);
        } catch (\Throwable $error) {
            $this->logger->error('Surprise gift claim failed; transaction rolled back.', ['exception' => $error, 'userId' => $user->getId(), 'appearanceId' => $id]);
            return $this->reply(['success' => false, 'retryable' => true, 'message' => 'L’attribution n’a pas pu être confirmée. Réessayez : aucun cadeau ne sera créé en double.'], 503);
        }
    }

    private function reseller(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User || $user->getType() !== 'Revendeur') { throw $this->createAccessDeniedException('Cet espace est réservé aux revendeurs.'); }
        return $user;
    }

    private function appearanceData(SurpriseAppearance $appearance): array
    {
        $campaign = $appearance->getCampaign();
        return ['id' => $appearance->getId(), 'campaign' => $campaign->getName(), 'chapelets' => $campaign->getQuantity(), 'quantity' => $campaign->getSimQuantity(),
            'name' => $campaign->getSimType()?->getNom(), 'startsAt' => $appearance->getStartsAt()->format(DATE_ATOM), 'endsAt' => $appearance->getEndsAt()->format(DATE_ATOM),
            'claimUntil' => $appearance->getClaimUntil()->format(DATE_ATOM), 'claimUrl' => $this->generateUrl('surprise_gift_claim', ['id' => $appearance->getId()])];
    }

    private function winData(SurpriseWin $win): array
    {
        return ['id' => $win->getId(), 'chapelets' => $win->getChapelets(), 'quantity' => $win->getQuantity(), 'name' => $win->getGiftName(),
            'orderNumber' => $win->getCommande()->getNumero(), 'orderUrl' => $this->generateUrl('lignes_commande_show', ['numeroCommande' => $win->getCommande()->getNumero()]),
            'invoiceUrl' => $this->generateUrl('facture_client_detail', ['id' => $win->getInvoice()->getId()]),
            'creditUrl' => $this->generateUrl('facture_client_detail', ['id' => $win->getCreditNote()->getId()])];
    }

    private function reply(array $data, int $status = 200): JsonResponse
    {
        $response = $this->json($data, $status);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        return $response;
    }
}
