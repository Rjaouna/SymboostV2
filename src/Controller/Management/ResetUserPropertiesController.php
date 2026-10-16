<?php
// src/Controller/Management/ResetUserPropertiesController.php
namespace App\Controller\Management;

use App\Service\MonthlyUsageResetService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class ResetUserPropertiesController extends AbstractController
{
	public function __construct(private readonly MonthlyUsageResetService $monthlyUsageResetService)
	{
	}

	#[Route('/management/reset-user-properties', name: 'reset_user_properties', methods: ['POST'])]
	public function resetUserProperties(Request $request): Response
	{
        if (!$this->isCsrfTokenValid('reset_monthly_usage', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('La confirmation a expiré.');
        }
		// Le mot de passe ou mot-clé que vous voulez vérifier
		$secretWord = 'password';

		// Récupère le mot de passe saisi dans le formulaire
		$passwordEntered = $request->request->get('password');

		// Compare le mot saisi avec le mot prédéfini
		if ($passwordEntered === $secretWord) {
			$result = $this->monthlyUsageResetService->reset();

			$this->addFlash('success', 'La réinitialisation des usages mensuels a été effectuée avec succès.');

			if ($result->notificationsFailed > 0) {
				$this->addFlash('warning', sprintf(
					'%d notification(s) n\'ont pas pu être envoyée(s). Les usages ont bien été réinitialisés.',
					$result->notificationsFailed,
				));
			}

			// Redirige vers la page appropriée après l'exécution de la commande
			return $this->redirectToRoute('app_syma_business');  // Remplacez par votre route cible
		}

		// Si le mot de passe est incorrect, afficher un message d'erreur
		$this->addFlash('error', 'Le mot de passe est incorrect.');

		// Redirige vers la page précédente
		return $this->redirectToRoute('app_syma_business');  // Remplacez par votre route cible
	}
}
