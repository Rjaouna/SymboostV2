<?php

namespace App\Controller\Management;

use App\Service\SimCardPublicationService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SimCardMigrationController extends AbstractController
{
    #[Route('/management/migrate-sim-cards', name: 'migrate_sim_cards', methods: ['POST'])]
    public function migrate(Request $request, SimCardPublicationService $publicationService, LoggerInterface $logger): Response
    {
        if (!$this->isCsrfTokenValid('publish_sim_cards', $request->request->getString('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return $this->json([
                    'success' => false,
                    'message' => 'La demande de synchronisation a expiré. Réessayez.',
                ], Response::HTTP_FORBIDDEN);
            }

            $this->addFlash('error', 'La demande de synchronisation a expiré. Réessayez.');

            return $this->redirectToRoute('app_pending_sim_cards_index');
        }

        try {
            $result = $publicationService->publish();
        } catch (\Throwable $exception) {
            $logger->error('SIM card publication failed.', ['exception' => $exception]);
            if ($request->isXmlHttpRequest()) {
                return $this->json([
                    'success' => false,
                    'message' => 'La synchronisation n’a pas pu être terminée. Vérifiez le résultat avant de relancer l’opération.',
                ], Response::HTTP_SERVICE_UNAVAILABLE);
            }

            $this->addFlash('error', 'La synchronisation n’a pas pu être terminée. Vérifiez le résultat avant de relancer l’opération.');

            return $this->redirectToRoute('app_pending_sim_cards_index');
        }

        $message = !$result->hasProcessedCards()
            ? 'Aucune carte n’est en attente de publication.'
            : sprintf(
                'Synchronisation terminée : %d carte(s) publiée(s), %d carte(s) déjà présente(s) rapprochée(s).',
                $result->publishedCards,
                $result->reconciledCards,
            );

        if ($request->isXmlHttpRequest()) {
            return $this->json([
                'success' => true,
                'message' => $message,
                'publishedCards' => $result->publishedCards,
                'reconciledCards' => $result->reconciledCards,
                'processedCards' => $result->publishedCards + $result->reconciledCards,
            ]);
        }

        $this->addFlash($result->hasProcessedCards() ? 'success' : 'info', $message);

        return $this->redirectToRoute('app_pending_sim_cards_index');
    }
}
