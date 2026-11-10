<?php

namespace App\Controller;

use App\Service\InvoiceGenerationReadiness;
use App\Service\InvoiceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use DateTimeImmutable;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class FactureController extends AbstractController
{
	public function __construct(private readonly InvoiceGenerationReadiness $invoiceGenerationReadiness) {}

	#[Route('/generate-invoices-fac', name: 'generate_all_invoices_fac', methods: ['GET', 'POST'])]
	public function generateInvoices(Request $request, InvoiceService $invoiceService): Response
	{
		if (!$request->isMethod('POST')) {
			return $this->redirectToRoute('app_facture_list');
		}

		if (!$this->isCsrfTokenValid('invoice_generation', (string) $request->headers->get('X-CSRF-TOKEN'))) {
			return $this->json(['success' => false, 'message' => 'Votre session a expiré. Rechargez la page puis réessayez.'], Response::HTTP_FORBIDDEN);
		}

		$missingSimTypes = $this->invoiceGenerationReadiness->getMissingSimTypes();

		if ([] !== $missingSimTypes) {
			return $this->json(['success' => false, 'message' => $this->invoiceGenerationReadiness->getUnavailableReason($missingSimTypes)], Response::HTTP_UNPROCESSABLE_ENTITY);
		}

		try {
			$generatedInvoices = $invoiceService->generateSalesInvoicesForMonth(new DateTimeImmutable());
		} catch (\DomainException $error) {
			return $this->json(['success' => false, 'message' => $error->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
		}

		return $this->json([
			'success' => true,
			'message' => sprintf(
				'Génération terminée : %d facture%s créée%s. Les avoirs de bonus éventuels ont été pris en compte.',
				$generatedInvoices,
				$generatedInvoices > 1 ? 's' : '',
				$generatedInvoices > 1 ? 's' : ''
			),
		]);
	}
}
