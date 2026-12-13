<?php

namespace App\Controller\Management;

use App\Repository\UsageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class UsageController extends AbstractController
{
	#[Route('/admin/usages/reset-consommation', name: 'reset_consommation', methods: ['GET', 'POST'])]
	public function resetConsommation(Request $request, UsageRepository $usageRepository, EntityManagerInterface $entityManager): Response
	{
		// Vérifier que l'utilisateur a le rôle d'administrateur
		$this->denyAccessUnlessGranted('ROLE_ADMIN');

        if ($request->isMethod('GET')) {
            return $this->render('maintenance/confirm.html.twig', [
                'title' => 'Réinitialiser les compteurs tarifaires',
                'description' => 'Cette action remet à zéro les compteurs des paliers tarifaires de tournée pour tous les clients et tous les types de cartes. Les usages mensuels, les cadeaux, les commandes et les factures sont conservés.',
                'action_route' => 'reset_consommation',
                'token_id' => 'reset_consumption',
                'confirm_label' => 'Réinitialiser les compteurs tarifaires',
            ]);
        }
        if (!$this->isCsrfTokenValid('reset_consumption', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('La confirmation a expiré.');
        }

		$entityManager->getConnection()->transactional(function () use ($usageRepository, $entityManager): void {
			$usages = $usageRepository->createQueryBuilder('u')->orderBy('u.id', 'ASC')->getQuery()
				->setLockMode(\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE)->getResult();
			foreach ($usages as $usage) $usage->setConsomation(0)->setCounterGeneration($usage->getCounterGeneration() + 1);
			$entityManager->flush();
		});

		// Ajouter un message flash pour informer l'utilisateur
		$this->addFlash('success', 'La consommation de tous les utilisateurs a été réinitialisée à 0.');

		// Rediriger vers la liste des usages
		return $this->redirectToRoute('app_syma_business');
	}
}
