<?php

namespace App\Controller;

use App\Entity\SimType;
use App\Service\DatabaseResetCatalog;
use App\Service\DatabaseResetPolicy;
use App\Service\SelectiveDatabaseReset;
use App\Service\SimTypeVisuals;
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
    #[Route('/reset-database/preview', name: 'app_database_reset_preview', methods: ['GET'])]
    public function preview(EntityManagerInterface $entityManager, DatabaseResetPolicy $policy): JsonResponse
    {
        if (!$policy->isEnabled()) {
            return $this->json(['success' => false, 'message' => 'Action désactivée.'], Response::HTTP_FORBIDDEN);
        }
        $counts = $entityManager->getConnection()->fetchAssociative(
            "SELECT COUNT(CASE WHEN status = 'pending' THEN 1 END) AS pending_count,
                    COUNT(CASE WHEN live_mode = 1 THEN 1 END) AS live_count FROM order_checkout"
        );
        return $this->json(['success' => true, 'pending' => (int) $counts['pending_count'], 'live' => (int) $counts['live_count']]);
    }

    #[Route('/reset-database', name: 'app_database_reset', methods: ['POST'])]
    public function resetDatabase(
        Request $request,
        EntityManagerInterface $entityManager,
        KernelInterface $kernel,
        DatabaseResetPolicy $databaseResetPolicy,
        LoggerInterface $logger,
        SimTypeVisuals $visuals,
    ): JsonResponse {
        if (!$databaseResetPolicy->isEnabled()) {
            return $this->json(['success' => false, 'message' => 'Cette opération est désactivée dans cet environnement.'], Response::HTTP_FORBIDDEN);
        }
        if (!$this->isCsrfTokenValid('database_reset', $request->getPayload()->getString('_token'))) {
            return $this->json(['success' => false, 'message' => 'La confirmation a expiré. Rechargez la page avant de réessayer.'], Response::HTTP_FORBIDDEN);
        }
        if (strtoupper(trim($request->getPayload()->getString('confirmation'))) !== 'VIDER') {
            return $this->json(['success' => false, 'message' => 'Saisissez VIDER pour confirmer la suppression.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $keys = $request->getPayload()->all()['selections'] ?? [];
        try {
            if (!is_array($keys) || !$keys) throw new \InvalidArgumentException('Sélectionnez au moins une catégorie.');
            $expanded = DatabaseResetCatalog::expand($keys);
            if (array_diff($expanded, $keys)) throw new \InvalidArgumentException('Des dépendances manquent à la sélection. Rechargez la page.');
        } catch (\InvalidArgumentException $exception) {
            return $this->json(['success' => false, 'message' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $connection = $entityManager->getConnection();
        $images = [];
        try {
            $connection->beginTransaction();
            if (in_array('sim_types', $expanded, true)) {
                $images = $entityManager->createQuery('SELECT DISTINCT t.imageFilename AS filename FROM '.SimType::class.' t WHERE t.imageFilename IS NOT NULL')->getScalarResult();
            }
            $steps = (new SelectiveDatabaseReset())->execute($entityManager, $expanded, $request->getPayload()->getString('include_protected_payments') === '1');
            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) $connection->rollBack();
            $logger->error('Selective database reset failed.', ['environment' => $kernel->getEnvironment(), 'exception' => $exception]);
            return $this->json([
                'success' => false,
                'message' => $exception instanceof \DomainException ? $exception->getMessage() : 'La réinitialisation a échoué. Aucune suppression n’a été validée.',
            ], $exception instanceof \DomainException ? Response::HTTP_CONFLICT : Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $entityManager->clear();
        $remainingImages = 0;
        foreach ($images as $image) {
            try {
                if (!$visuals->remove($image['filename'])) ++$remainingImages;
            } catch (\Throwable $exception) {
                ++$remainingImages;
                $logger->warning('Database reset image cleanup failed.', ['exception' => $exception]);
            }
        }
        $logger->warning('Selective database reset completed.', ['selections' => $expanded, 'steps' => $steps]);
        return $this->json([
            'success' => true,
            'message' => 'Les données sélectionnées ont été réinitialisées.'.($remainingImages ? ' Certains anciens visuels n’ont pas pu être supprimés.' : ''),
            'steps' => $steps,
        ]);
    }
}
