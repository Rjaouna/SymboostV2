<?php

namespace App\Controller;

use App\Entity\Commande;
use App\Entity\Facture;
use App\Entity\LigneFacture;
use App\Repository\CommandeRepository;
use App\Repository\UserRepository;
use App\Service\InvoiceGenerationReadiness;
use App\Service\InvoiceService;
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

		// Vérifier si des commandes sont encore en état "en_cours"
		$commandesEnCours = $this->commandeRepository->findBy(['status' => 'en_cours']);

		if (count($commandesEnCours) > 0) {
			return $this->json(['success' => false, 'message' => 'Il existe des commandes en cours. Veuillez les finaliser avant de générer les factures.'], Response::HTTP_UNPROCESSABLE_ENTITY);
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
			// Cumuler les quantités et montants pour chaque type de carte SIM
			$simTypes = [];
			$totalMontant = 0;

			foreach ($commandes as $commande) {
				$simType = $commande->getTypeSim();
				if (!isset($simTypes[$simType->getId()])) {
					$simTypes[$simType->getId()] = [
						'qte' => 0,
						'montantHt' => 0,
						'simType' => $simType
					];
				}

				$simTypes[$simType->getId()]['qte'] += $commande->getQte();
				$simTypes[$simType->getId()]['montantHt'] += $commande->getTotal();
				$totalMontant += $commande->getTotal();
			}

			// Créer une facture pour ce client
			$facture = new Facture();
			$facture->setNumeroFacture('FAC_' . uniqid());
			$facture->setClient($client);
			$facture->setMontantHT($totalMontant);
			$facture->setMontantTVA($totalMontant * 0.2); // Par exemple, TVA à 20%
			$facture->setMontantTTC($totalMontant * 1.2); // Montant TTC
			$facture->setType('FAC');
			$facture->setStatutPaiement('Non payé');
			$facture->setModePaiement('Non défini');

			// Créer des lignes de facture pour chaque type de carte SIM
			foreach ($simTypes as $simTypeData) {
				$ligneFacture = new LigneFacture();

				// Assigner la facture à la ligne de facture
				$ligneFacture->setFacture($facture);

				// Assigner le type de carte SIM
				$ligneFacture->setTypeCarteSim($simTypeData['simType']->getNom()); // Utiliser le nom ou une propriété du type de carte SIM

				// Assigner la quantité
				$ligneFacture->setQuantite($simTypeData['qte']);

				// Assigner le prix unitaire HT
				$prixUnitaireHT = $simTypeData['simType']->getPrix(); // On suppose que `getPrixUnitaireHT()` existe dans l'entité `SimType`
				$ligneFacture->setPrixUnitaireHT($prixUnitaireHT);

				// Calculer le montant total HT pour cette ligne
				$montantTotalHT = $prixUnitaireHT * $simTypeData['qte'];
				$ligneFacture->setMontantTotalHT($montantTotalHT);

				// Ajouter la ligne de facture à la facture
				$facture->addLigneFacture($ligneFacture);
			}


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
