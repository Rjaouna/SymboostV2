<?php

namespace App\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class DatabaseResetController extends AbstractController
{
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/reset-database/{key}', name: 'reset_database', methods: ['DELETE'])]
    public function resetDatabase(EntityManagerInterface $em, KernelInterface $kernel, string $key): JsonResponse
    {
        if (!in_array($kernel->getEnvironment(), ['dev', 'test'], true)) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Réinitialisation désactivée dans cet environnement.'
            ], 403);
        }

        if ($key !== "SECRET123") {
            return new JsonResponse([
                'success' => false,
                'message' => 'Clé invalide'
            ], 403);
        }

        try {
            $entities = [
                \App\Entity\LigneFacture::class,
                \App\Entity\Facture::class,

                \App\Entity\LignesCommande::class,
                \App\Entity\Commande::class,

                \App\Entity\CarteSim::class,
                \App\Entity\PendingSimCards::class,

                \App\Entity\Chapelet::class,

               
               
            ];

            foreach ($entities as $entityClass) {
                $em->createQueryBuilder()
                    ->delete($entityClass, 'e')
                    ->getQuery()
                    ->execute();
            }

            return new JsonResponse([
                'success' => true,
                'message' => 'Base nettoyée avec succès.'
            ]);

        } catch (\Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
