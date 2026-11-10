<?php

namespace App\Controller\Management;

use App\Entity\User;
use App\Service\BonusRedemptionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/management/bonus/management')]
final class BonusManagementController extends AbstractController
{
    #[Route('/redeem', name: 'app_bonus_management_redeem', methods: ['POST'])]
    public function redeem(
        Request $request,
        BonusRedemptionService $bonusRedemption,
        CsrfTokenManagerInterface $csrfTokenManager,
    ): JsonResponse {
        /** @var User|null $user */
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['success' => false, 'message' => 'Authentification requise.'], Response::HTTP_UNAUTHORIZED);
        }

        $csrfToken = $request->headers->get('X-CSRF-TOKEN');
        if (!$csrfTokenManager->isTokenValid(new CsrfToken('bonus_redeem', (string) $csrfToken))) {
            return $this->json(['success' => false, 'message' => 'Votre session a expiré. Rechargez la page puis réessayez.'], Response::HTTP_FORBIDDEN);
        }

        try {
            $payload = $request->toArray();
            $result = $bonusRedemption->redeem($user, is_array($payload['items'] ?? null) ? $payload['items'] : []);
        } catch (\JsonException|\Symfony\Component\HttpFoundation\Exception\JsonException) {
            return $this->json(['success' => false, 'message' => 'Données de validation invalides.'], Response::HTTP_BAD_REQUEST);
        } catch (\DomainException $exception) {
            return $this->json(['success' => false, 'message' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\Throwable) {
            return $this->json(['success' => false, 'message' => 'L’opération n’a pas pu être enregistrée.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->json([
            'success' => true,
            'message' => sprintf('Opération enregistrée: %d chapelet%s traité%s.', $result['redeemedBundles'], $result['redeemedBundles'] > 1 ? 's' : '', $result['redeemedBundles'] > 1 ? 's' : ''),
            'balanceCents' => $result['balanceCents'],
        ]);
    }
}
