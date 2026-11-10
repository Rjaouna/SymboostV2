<?php

namespace App\Controller;

use App\Service\InvoiceService;
use App\Service\InvoiceGenerationReadiness;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class InvoiceController extends AbstractController
{
	#[Route('/generate-invoices-avv', name: 'generate_all_invoices_avv', methods: ['POST'])]
	public function generateAllInvoices(
		Request $request,
		InvoiceService $invoiceService,
		InvoiceGenerationReadiness $invoiceGenerationReadiness
	): Response
	{
		if (!$this->isCsrfTokenValid('invoice_generation', $request->headers->get('X-CSRF-TOKEN') ?? $request->request->getString('_token'))) {
			throw $this->createAccessDeniedException('La confirmation a expiré.');
		}
		// Vérifier si l'utilisateur est un administrateur
		if (!$this->isGranted('ROLE_ADMIN')) {
			return new Response('Accès refusé. Vous devez être un administrateur pour générer des factures.', Response::HTTP_FORBIDDEN);
		}

		$missingSimTypes = $invoiceGenerationReadiness->getMissingSimTypes();
		if ([] !== $missingSimTypes) {
			$this->addFlash('warning', $invoiceGenerationReadiness->getUnavailableReason($missingSimTypes));

			return $this->redirectToRoute('app_facture_list');
		}

		// Appeler le service pour générer les factures pour tous les utilisateurs
		if (!$invoiceService->generateInvoicesForAllUsers()) {
			$this->addFlash('warning', 'La génération a été interrompue car sa configuration est incomplète.');

			return $this->redirectToRoute('app_facture_list');
		}

		$this->addFlash('success', 'Les factures et les avoirs ont été générés avec succès. Vous pouvez les consulter dans votre espace de gestion');

		return $this->redirectToRoute('app_facture_list');
	}
}
