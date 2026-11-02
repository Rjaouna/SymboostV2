<?php

namespace App\Controller;

use App\Entity\Facture;
use App\Repository\CommandeRepository;
use App\Repository\UserRepository;
use App\Service\InvoiceGenerationReadiness;
use App\Service\InvoiceService;
use App\Service\InvoiceNumberingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use DateTimeImmutable;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class FactureController extends AbstractController
{
	private $commandeRepository;
	private $entityManager;
	private $userRepository;
	private InvoiceGenerationReadiness $invoiceGenerationReadiness;

	public function __construct(
		CommandeRepository $commandeRepository,
		EntityManagerInterface $entityManager,
		UserRepository $userRepository,
		InvoiceGenerationReadiness $invoiceGenerationReadiness
	)
	{
		$this->commandeRepository = $commandeRepository;
		$this->entityManager = $entityManager;
		$this->userRepository = $userRepository;
		$this->invoiceGenerationReadiness = $invoiceGenerationReadiness;
	}

	#[Route('/generate-invoices-fac', name: 'generate_all_invoices_fac', methods: ['GET', 'POST'])]
	public function generateInvoices(Request $request, InvoiceService $invoiceService, InvoiceNumberingService $invoiceNumbering): Response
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

		// Récupérer la date du début et de la fin du mois
		$startDate = (new DateTimeImmutable('first day of this month'))->setTime(0, 0, 0);
		$endDate = (new DateTimeImmutable('last day of this month'))->setTime(23, 59, 59);

		// Récupérer tous les utilisateurs (clients)
		$clients = $this->userRepository->findAll();

		$generatedInvoices = 0;
		foreach ($clients as $client) {
			// Récupérer toutes les commandes de ce client pour le mois donné
			$commandes = $this->commandeRepository->findCommandesByClientAndMonth($client->getId(), $startDate, $endDate);
			if (count($commandes) === 0) {
				// Passer au client suivant si aucune commande non facturée n'est trouvée
				continue;
			}
            $facture = (new Facture())->setClient($client)->setType('FAC')->setStatutPaiement('Non payé')->setModePaiement('Non défini');
            $invoiceService->addSalesOrders($facture, $commandes);
            $invoiceNumbering->assignNumber($facture);


			// Sauvegarder la facture dans la base de données
			$this->entityManager->persist($facture);
			$generatedInvoices++;
			// Marquer toutes les commandes de ce client comme facturées
			foreach ($commandes as $commande) {
				$commande->setFactured(true);
				$this->entityManager->persist($commande);
			}
		}
			// Sauvegarder toutes les modifications
			$this->entityManager->flush();
		
		if (!$invoiceService->generateInvoicesForAllUsers()) {
			return $this->json(['success' => false, 'message' => 'La génération des avoirs n’a pas pu être terminée.'], Response::HTTP_UNPROCESSABLE_ENTITY);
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
