<?php

namespace App\Controller;

use App\Entity\CarteSim;
use App\Entity\Chapelet;
use App\Entity\Commande;
use App\Entity\Facture;
use App\Entity\LigneFacture;
use App\Entity\LignesCommande;
use App\Entity\PendingSimCards;
use App\Service\DatabaseResetPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class DatabaseResetController extends AbstractController
{
    /**
     * This maintenance operation requires an explicit production feature flag.
     * Invoice numbering sequences are not part of the reset: assigned references stay unique.
     *
     * @return list<array{key: string, label: string, entity: class-string}>
     */
    private function resetSteps(): array
    {
        return [
            ['key' => 'invoice_lines', 'label' => 'Lignes de facture', 'entity' => LigneFacture::class],
            ['key' => 'invoices', 'label' => 'Factures et avoirs', 'entity' => Facture::class],
            ['key' => 'order_lines', 'label' => 'Lignes de commande', 'entity' => LignesCommande::class],
            ['key' => 'orders', 'label' => 'Commandes', 'entity' => Commande::class],
            ['key' => 'sim_cards', 'label' => 'Cartes SIM', 'entity' => CarteSim::class],
            ['key' => 'pending_sim_cards', 'label' => 'Cartes SIM en attente', 'entity' => PendingSimCards::class],
            ['key' => 'chapelets', 'label' => 'Chapelets', 'entity' => Chapelet::class],
        ];
    }

    #[Route('/reset-database', name: 'app_database_reset', methods: ['POST'])]
    public function resetDatabase(
        Request $request,
        EntityManagerInterface $entityManager,
        KernelInterface $kernel,
        DatabaseResetPolicy $databaseResetPolicy,
        LoggerInterface $logger,
    ): JsonResponse {
        if (!$databaseResetPolicy->isEnabled()) {
            return $this->json([
                'success' => false,
                'message' => 'Cette opération est désactivée dans cet environnement.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (!$this->isCsrfTokenValid('database_reset', $request->getPayload()->getString('_token'))) {
            return $this->json([
                'success' => false,
                'message' => 'La confirmation a expiré. Rechargez la page avant de réessayer.',
            ], Response::HTTP_FORBIDDEN);
        }

        $connection = $entityManager->getConnection();
        $completedSteps = [];

        try {
            $connection->beginTransaction();

            foreach ($this->resetSteps() as $step) {
                $deletedCount = $entityManager->createQueryBuilder()
                    ->delete($step['entity'], 'record')
                    ->getQuery()
                    ->execute();

                $completedSteps[] = [
                    'key' => $step['key'],
                    'label' => $step['label'],
                    'deleted' => $deletedCount,
                ];
            }

            $connection->commit();
            $entityManager->clear();

            $user = $this->getUser();
            $logger->warning('Database reset completed.', [
                'environment' => $kernel->getEnvironment(),
                'user' => is_object($user) && method_exists($user, 'getUserIdentifier') ? $user->getUserIdentifier() : null,
                'steps' => $completedSteps,
            ]);

            return $this->json([
                'success' => true,
                'message' => 'Les données opérationnelles ont été supprimées.',
                'steps' => $completedSteps,
            ]);
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            $logger->error('Database reset failed.', [
                'environment' => $kernel->getEnvironment(),
                'exception' => $exception,
            ]);

            return $this->json([
                'success' => false,
                'message' => 'La remise à zéro a échoué. Aucune donnée n’a été supprimée.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
