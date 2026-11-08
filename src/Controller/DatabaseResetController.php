<?php

namespace App\Controller;

use App\Entity\CarteSim;
use App\Entity\Chapelet;
use App\Entity\Commande;
use App\Entity\CommandeItem;
use App\Entity\Facture;
use App\Entity\LigneFacture;
use App\Entity\LignesCommande;
use App\Entity\PendingSimCards;
use App\Entity\SurpriseCampaign;
use App\Entity\SurpriseWin;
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
     * @return list<array{key: string, label: string, entity?: class-string, operation?: string}>
     */
    private function resetSteps(): array
    {
        return [
            ['key' => 'gift_campaigns', 'label' => 'Campagnes de cadeaux actives et compteurs de gains', 'operation' => 'campaigns'],
            ['key' => 'gift_history', 'label' => 'Historique des cadeaux attribués', 'entity' => SurpriseWin::class],
            ['key' => 'invoice_links', 'label' => 'Liens des avoirs aux factures', 'operation' => 'invoice_links'],
            ['key' => 'invoice_lines', 'label' => 'Lignes de facture', 'entity' => LigneFacture::class],
            ['key' => 'invoices', 'label' => 'Factures et avoirs', 'entity' => Facture::class],
            ['key' => 'requested_items', 'label' => 'Lignes des commandes groupées', 'entity' => CommandeItem::class],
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

        if (strtoupper(trim($request->getPayload()->getString('confirmation'))) !== 'VIDER') {
            return $this->json([
                'success' => false,
                'message' => 'Saisissez VIDER pour confirmer la suppression des données opérationnelles.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $connection = $entityManager->getConnection();
        $completedSteps = [];
        $currentStep = ['key' => 'transaction', 'label' => 'Démarrage de la transaction'];

        try {
            $connection->beginTransaction();

            foreach ($this->resetSteps() as $step) {
                $currentStep = $step;
                // Keep foreign keys enabled: unlink or delete child rows first.
                $affectedCount = match ($step['operation'] ?? 'delete') {
                    'campaigns' => $this->prepareGiftCampaigns($entityManager),
                    'invoice_links' => $entityManager->createQuery('UPDATE App\Entity\Facture f SET f.factureOrigine = NULL WHERE f.factureOrigine IS NOT NULL')->execute(),
                    default => $entityManager->createQueryBuilder()->delete($step['entity'], 'record')->getQuery()->execute(),
                };

                $completedSteps[] = [
                    'key' => $step['key'],
                    'label' => $step['label'],
                ] + [isset($step['operation']) ? 'updated' : 'deleted' => $affectedCount];
            }

            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            $logger->error('Database reset failed.', [
                'environment' => $kernel->getEnvironment(),
                'failed_step' => $currentStep['key'],
                'exception' => $exception,
            ]);

            return $this->json([
                'success' => false,
                'message' => sprintf('La remise à zéro a échoué à l’étape « %s ». Aucune donnée n’a été supprimée.', $currentStep['label']),
                'failedStep' => $currentStep['key'],
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        // Post-commit reporting must not claim that a committed reset was rolled back.
        $entityManager->clear();
        $user = $this->getUser();
        $logger->warning('Database reset completed.', [
            'environment' => $kernel->getEnvironment(),
            'user' => is_object($user) && method_exists($user, 'getUserIdentifier') ? $user->getUserIdentifier() : null,
            'steps' => $completedSteps,
        ]);
        return $this->json([
            'success' => true,
            'message' => 'Les données opérationnelles ont été supprimées. Les campagnes de cadeaux actives ont été mises en pause.',
            'steps' => $completedSteps,
        ]);
    }

    private function prepareGiftCampaigns(EntityManagerInterface $entityManager): int
    {
        // The UPDATE takes the same campaign row locks as gift claims. Retained
        // appearances become invalid even if an administrator later resumes a game.
        return $entityManager->createQueryBuilder()->update(SurpriseCampaign::class, 'c')
            ->set('c.status', 'CASE WHEN c.status = :live THEN :paused ELSE c.status END')
            ->set('c.winsCount', '0')->set('c.scheduleVersion', 'c.scheduleVersion + 1')->set('c.revision', 'c.revision + 1')
            ->set('c.updatedAt', ':now')
            ->where('c.status = :live OR c.winsCount > 0 OR c.id IN (SELECT IDENTITY(w.campaign) FROM '.SurpriseWin::class.' w)')
            ->setParameter('live', 'live')->setParameter('paused', 'paused')
            ->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->getQuery()->execute();
    }
}
