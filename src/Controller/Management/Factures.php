<?php

namespace App\Controller\Management;

use Doctrine\ORM\EntityManager;
use App\Repository\FactureRepository;
use App\Repository\SymaBusinessConfigRepository;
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
	private SymaBusinessConfigRepository $symaBusinessConfigRepository;

	public function __construct(
		FactureRepository $factureRepository,
		EntityManagerInterface $entityManager,
		InvoiceGenerationReadiness $invoiceGenerationReadiness,
		SymaBusinessConfigRepository $symaBusinessConfigRepository,
		private readonly \App\Service\InvoiceFulfilment $fulfilment,
	)
	{
		$this->factureRepository = $factureRepository;
		$this->entityManager = $entityManager;
		$this->invoiceGenerationReadiness = $invoiceGenerationReadiness;
		$this->symaBusinessConfigRepository = $symaBusinessConfigRepository;
	}

	#[Route('/app/factures', name: 'app_facture_list')]
	#[IsGranted('ROLE_ADMIN')]
	public function factureList(Request $request): Response
	{
		return $this->render('interfaces_admin/factures/index.html.twig', array_merge(
			$this->getWorkspaceContext($request),
			$this->getInvoiceGenerationContext()
		));
	}

	#[Route('/app/factures/liste', name: 'app_facture_workspace_list', methods: ['GET'])]
	#[IsGranted('ROLE_ADMIN')]
	public function workspaceList(Request $request): Response
	{
		$context = $this->getWorkspaceContext($request);

		return $this->json([
			'html' => $this->renderView('interfaces_admin/factures/_table.html.twig', [
				'factures' => $context['factures'],
				'is_admin_view' => true,
				'invoice_fulfilment' => $context['invoice_fulfilment'],
			]),
			'summary' => $context['invoice_summary'],
		]);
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

		if ($facture->getType() === 'AVV') {
			if ($request->isXmlHttpRequest()) {
				return $this->json(['success' => false, 'message' => 'Un avoir ne peut pas être marqué comme réglé.'], Response::HTTP_UNPROCESSABLE_ENTITY);
			}

			$this->addFlash('info', 'Un avoir ne peut pas être marqué comme réglé.');

			return $this->redirectToRoute('app_facture_list');
		}

		if ($facture->isSoldeeParAvoir()) {
			if ($request->isXmlHttpRequest()) {
				return $this->json(['success' => false, 'message' => 'Cette facture est déjà intégralement soldée par un avoir.'], Response::HTTP_UNPROCESSABLE_ENTITY);
			}

			$this->addFlash('info', 'Cette facture est déjà intégralement soldée par un avoir.');

			return $this->redirectToRoute('app_facture_list');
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
			'facture' => $facture,
			'issuer' => $this->getInvoiceIssuer(),
		]);
	}

    #[Route('/commercial/factures/{id}', name: 'commercial_field_invoice', requirements: ['id' => '\\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_COMMERCIAL')]
    public function fieldSaleInvoice(int $id, \App\Service\FieldSaleInvoicing $invoicing): Response
    {
        $invoice = $this->factureRepository->find($id);
        if (!$invoice) throw $this->createNotFoundException('Facture introuvable.');
        if (!$this->isGranted('ROLE_ADMIN') && !$invoicing->canRead($invoice, $this->getUser())) throw $this->createAccessDeniedException();
        return $this->render('interfaces_admin/factures/show.html.twig', [
            'facture' => $invoice, 'issuer' => $this->getInvoiceIssuer(),
            'back_route' => $this->isGranted('ROLE_ADMIN') ? 'app_facture_list' : 'commercial_clients',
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
			'facture' => $facture,
			'issuer' => $this->getInvoiceIssuer(),
		]);
	}

	#[Route('/app/factures/{id}/modal', name: 'app_facture_modal', methods: ['GET'])]
	#[IsGranted('ROLE_ADMIN')]
	public function factureModal(int $id): Response
	{
		$facture = $this->factureRepository->find($id);
		if (!$facture) {
			throw $this->createNotFoundException('Facture introuvable.');
		}

		return $this->render('interfaces_admin/factures/_detail.html.twig', [
			'facture' => $facture,
			'modal_view' => true,
			'issuer' => $this->getInvoiceIssuer(),
		]);
	}

	/** @return array{company: string, address: string, phone: string, siren: string, siret: string, vat: string} */
	private function getInvoiceIssuer(): array
	{
		$config = $this->symaBusinessConfigRepository->findOneBy([]);

		return [
			'company' => $this->configuredValue($config?->getRaisonSociale(), 'PRO-MOBILE'),
			'address' => $this->configuredValue($config?->getAdresse(), '30 PLACE DE LA NOUVELLE AVENTURE, 59000 LILLE'),
			'phone' => $this->configuredValue($config?->getNumeroDeTelephone(), '03 20 86 16 64'),
			'siren' => $this->configuredValue($config?->getNumeroDeRegistre(), '531565596'),
			'siret' => $this->configuredValue($config?->getNumeroSiret(), '53156559600016'),
			'vat' => $this->configuredValue($config?->getNumeroDeTvaIntracommunautaire(), 'FR19531565596'),
		];
	}

	private function configuredValue(?string $value, string $fallback): string
	{
		$value = trim((string) $value);

		return '' === $value || '0000000000' === preg_replace('/\D+/', '', $value) ? $fallback : $value;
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

	/** @return array{factures: array, invoice_summary: array{total: int, pending: int, paid: int, outstanding: float, billed: float}} */
	private function getWorkspaceContext(Request $request): array
	{
		$factures = $this->factureRepository->findForWorkspace(
			trim($request->query->getString('search')),
			$request->query->getString('document'),
			$request->query->getString('payment'),
			true,
		);
		$summary = ['total' => count($factures), 'pending' => 0, 'paid' => 0, 'outstanding' => 0.0, 'billed' => 0.0];
		foreach ($factures as $facture) {
			if ($facture->getType() === 'AVV') {
				continue;
			}
			$summary['billed'] += (float) $facture->getMontantTTC();
			if ($facture->getStatutPaiement() === 'Payé' || $facture->isSoldeeParAvoir()) {
				$summary['paid']++;
			} else {
				$summary['pending']++;
				$summary['outstanding'] += $facture->getMontantRestantTtc();
			}
		}
		return ['factures' => $factures, 'invoice_summary' => $summary, 'invoice_fulfilment' => $this->fulfilment->summaries($factures)];
	}

	
}
