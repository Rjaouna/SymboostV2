<?php

namespace App\Controller\Management;

use Doctrine\ORM\EntityManager;
use App\Repository\FactureRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\InvoiceGenerationReadiness;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class Factures extends AbstractController
{
	private $entityManager;
	private $factureRepository;
	private InvoiceGenerationReadiness $invoiceGenerationReadiness;

	public function __construct(
		FactureRepository $factureRepository,
		EntityManagerInterface $entityManager,
		InvoiceGenerationReadiness $invoiceGenerationReadiness
	)
	{
		$this->factureRepository = $factureRepository;
		$this->entityManager = $entityManager;
		$this->invoiceGenerationReadiness = $invoiceGenerationReadiness;
	}

	#[Route('/app/factures', name: 'app_facture_list')]
	#[IsGranted('ROLE_ADMIN')]
	public function factureList(): Response
	{
		// Récupérer toutes les factures
		$factures = $this->factureRepository->findAll();

		// Passer les factures à la vue
		return $this->render('interfaces_admin/factures/index.html.twig', array_merge(
			['factures' => $factures],
			$this->getInvoiceGenerationContext()
		));
	}

	#[Route('/facture/{id}/update-paiement', name: 'facture_update_paiement', methods: ['POST'])]
	#[IsGranted('ROLE_ADMIN')]
	public function factureUpdatePaiement(int $id, Request $request): Response
	{
		// Récupérer la facture à partir de l'ID
		$facture = $this->factureRepository->find($id);

		if (!$facture) {
			if ($request->isXmlHttpRequest()) {
				return $this->json(['success' => false, 'message' => 'Facture non trouvée.'], Response::HTTP_NOT_FOUND);
			}

			// Si la facture n'existe pas, rediriger ou afficher une erreur
			throw $this->createNotFoundException('Facture non trouvée.');
		}

		if (!$this->isCsrfTokenValid('update-paiement-'.$facture->getId(), $request->request->get('_token'))) {
			if ($request->isXmlHttpRequest()) {
				return $this->json(['success' => false, 'message' => 'Jeton de sécurité invalide.'], Response::HTTP_FORBIDDEN);
			}

			$this->addFlash('error', 'Jeton de sécurité invalide.');
			return $this->redirectToRoute('app_facture_list');
		}

		// Récupérer la valeur envoyée depuis le formulaire
		$modePaiement = $request->request->get('modePaiement');

		// Mettre à jour le statut de la facture et éventuellement d'autres champs
		$facture->setStatutPaiement('Payé');
		$facture->setModePaiement($modePaiement);
		$facture->setPaiementAt(new \DateTimeImmutable());

		// Sauvegarder la facture
		$this->entityManager->flush();

		if ($request->isXmlHttpRequest()) {
			return $this->json([
				'success' => true,
				'message' => 'Le paiement a été validé avec succès.',
				'modePaiement' => $modePaiement,
				'paidAt' => $facture->getPaiementAt()?->format('d/m/Y'),
			]);
		}

		// Rediriger vers la liste des factures avec un message flash
		$this->addFlash('success', 'Le paiement a été validé avec succès.');

		return $this->redirectToRoute('app_facture_list');
	}

	
	#[Route('factures/client', name: 'app_facture_client')]
	#[IsGranted('ROLE_USER')]
	public function factureClient(): Response
	{
		// Récupérer l'utilisateur connecté
		$user = $this->getUser();

		// Vérifier si l'utilisateur est bien connecté
		if (!$user) {
			// Rediriger vers une page de connexion si l'utilisateur n'est pas connecté
			return $this->redirectToRoute('app_login');
		}

		// Récupérer toutes les factures pour l'utilisateur connecté
		$factures = $this->factureRepository->findBy(['client' => $user]);

		// Passer les factures à la vue
		return $this->render('interfaces_users/factures/index.html.twig', array_merge(
			['factures' => $factures],
			$this->getInvoiceGenerationContext()
		));
	}

	#[Route('/facture/client/{id}', name: 'facture_client_detail')]
	#[IsGranted('ROLE_USER')]
	public function factureClientDetail(int $id): Response
	{
		// Récupérer une facture spécifique et ses lignes
		$facture = $this->factureRepository->find($id);

		// Vérifier si la facture existe
		if (!$facture) {
			throw $this->createNotFoundException('Facture non trouvée');
		}

		$user = $this->getUser();
		if (!$this->isGranted('ROLE_ADMIN') && $facture->getClient()?->getId() !== $user?->getId()) {
			throw $this->createAccessDeniedException('Vous ne pouvez pas consulter cette facture.');
		}

		// Marquer la facture comme vue
		$facture->setSeen(true);

		// Sauvegarder le changement dans la base de données
		$this->entityManager->persist($facture);
		$this->entityManager->flush();

		// Passer la facture et ses lignes à la vue
		return $this->render('interfaces_users/factures/show.html.twig', [
			'facture' => $facture
		]);
	}

	#[Route('/facture/{id}', name: 'facture_detail')]
	#[IsGranted('ROLE_ADMIN')]
	public function factureDetail(int $id): Response
	{
		// Récupérer une facture spécifique et ses lignes
		$facture = $this->factureRepository->find($id);

		// Vérifier si la facture existe
		if (!$facture) {
			throw $this->createNotFoundException('Facture non trouvée');
		}
		

		// Passer la facture et ses lignes à la vue
		return $this->render('interfaces_admin/factures/show.html.twig', [
			'facture' => $facture
		]);
	}

	/** @return array<string, mixed> */
	private function getInvoiceGenerationContext(): array
	{
		$missingSimTypes = $this->invoiceGenerationReadiness->getMissingSimTypes();

		return [
			'invoice_generation_ready' => [] === $missingSimTypes,
			'invoice_generation_missing_types' => $missingSimTypes,
			'invoice_generation_unavailable_reason' => $this->invoiceGenerationReadiness->getUnavailableReason($missingSimTypes),
		];
	}

	
}
