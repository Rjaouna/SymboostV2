<?php

namespace App\Controller\Management;

use App\Entity\CarteSim;
use App\Entity\Commande;
use App\Entity\LignesCommande;
use App\Repository\CarteSimRepository;
use App\Repository\ChapeletRepository;
use App\Repository\CommandeRepository;
use App\Service\ChapeletCodeFormatValidator;
use App\Service\ChapeletScanDetailsPresenter;
use App\Service\CommercialWorkspace;
use App\Service\CommercialDeliverySummary;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class CommandeBipApiController extends AbstractController
{
	#[IsGranted('ROLE_ADMIN')]
	#[Route('/management/list/commande/{clientId}', name: 'biper_commande')]
	public function showBiperCommande(string $clientId, CommandeRepository $commandeRepo): Response
	{
		return $this->render('interfaces_admin/commandes_validation_api.html.twig', [
			'clientId' => $clientId,
			'initial_commandes' => $commandeRepo->findOpenScanSummariesByClientCode($clientId),
		]);
	}

	#[IsGranted('ROLE_ADMIN')]
	#[Route('/api/commandes/{clientId}', name: 'api_commandes_client', methods: ['GET'])]
	public function getCommandesClient(string $clientId, CommandeRepository $commandeRepo): JsonResponse
	{
		return new JsonResponse($commandeRepo->findOpenScanSummariesByClientCode($clientId));
	}

	#[IsGranted('ROLE_COMMERCIAL')]
	#[Route('/advinced/api/commandes/{clientId}', name: 'advinced_api_commandes_client', methods: ['GET'])]
    public function getAdvincedCommandesClient($clientId, Request $request, UserRepository $users, CommercialWorkspace $workspace, CommercialDeliverySummary $summaries): JsonResponse
    {
        $client = $users->find($clientId);
        if (!$client) return $this->json(['error' => 'Client introuvable.'], 404);
        $workspace->assertClientAccess($client);
        $sales = $workspace->sales($client, $this->getUser());
        if ($request->query->getBoolean('deliverySummary')) {
            return $this->json(['sales' => $sales, 'summaryHtml' => $this->renderView('interfaces_commercial/_delivery_summary.html.twig', [
                'delivery_summary' => $summaries->forClient($client, $this->getUser()),
            ])]);
        }
        return $this->json($sales);
    }

	#[IsGranted('ROLE_COMMERCIAL')]
	#[Route('/advinced/api/commandes/{clientId}/valider-livraison', name: 'advinced_api_commandes_valider_livraison', methods: ['POST'])]
	public function validateDeliveryCommands(
		$clientId,
		CommandeRepository $commandeRepo,
        Request $request, UserRepository $users, CommercialWorkspace $workspace,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('commercial_delivery_'.$clientId, $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Le formulaire a expiré. Rouvrez la livraison.'], 403);
        }
        $client = $users->find($clientId);
        if (!$client) return $this->json(['error' => 'Client introuvable.'], 404);
        $workspace->assertClientAccess($client);
		// Seules les ventes terrain de ce commercial peuvent être validées ici.
		$pendingInvoices = (int) $commandeRepo->createQueryBuilder('c')->select('COUNT(c.id)')
		->where('c.user = :clientId')
		->andWhere('c.canalVente = :canalVente')
		->andWhere('c.factured = :statutFacture')
			->andWhere('c.soldBy = :commercial')
		->setParameter('clientId', $clientId)
			->setParameter('commercial', $this->getUser()->getNomResponsable())
			->setParameter('canalVente', Commande::CANAL_TERRAIN)
			->setParameter('statutFacture', false)
			->getQuery()
			->getSingleScalarResult();

		if ($pendingInvoices === 0) {
			return new JsonResponse(['message' => 'Aucune vente terrain en attente de facturation pour ce client.'], JsonResponse::HTTP_OK);
		}

		return new JsonResponse([
			'message' => 'Livraison validée. Les ventes terrain seront reprises lors de la génération des factures.',
			'pendingInvoices' => $pendingInvoices,
		], JsonResponse::HTTP_OK);
	}


	#[IsGranted('ROLE_ADMIN')]
	#[Route('/api/biper/{clientId}', name: 'api_biper', methods: ['POST'])]
	public function biperChaplet(
		Request $request,
		string $clientId,
		CarteSimRepository $carteSimRepo,
		ChapeletRepository $chapeletRepo,
		CommandeRepository $commandeRepo,
		EntityManagerInterface $entityManager,
		ChapeletCodeFormatValidator $codeFormatValidator,
		ChapeletScanDetailsPresenter $scanDetailsPresenter,
	): JsonResponse {
		$data = json_decode($request->getContent(), true);
		$chapeletCode = isset($data['chapeletCode']) && is_scalar($data['chapeletCode'])
			? $codeFormatValidator->normalize((string) $data['chapeletCode'])
			: null;

		if (!$chapeletCode) {
			return $this->json(['error' => 'Le code chapelet est requis.'], 400);
		}

		// Recherche du chapelet par son code
		$chapelet = $chapeletRepo->findOneBy(['codeChapelet' => $chapeletCode]);

		if (!$chapelet) {
			return $this->json(['error' => 'Le chapelet est introuvable.'], 404);
		}

		// Récupérer le type de cartes SIM du chapelet
		$simType = $chapelet->getTypeCartes();  // Retourne un objet SimType

		// Vérifier si une commande en cours ou en attente existe pour ce client et ce type de SIM
		$commande = $commandeRepo->findOneBy([
			'code_client' => $clientId,
			'TypeSim' => $simType,  // Utilisation de la propriété TypeSim
			'status' => ['en_cours', 'en_attente']  // Vérification des statuts
		]);


		if (!$commande) {
			return $this->json(['error' => 'Aucune commande en cours ou en attente pour ce client.'], 404);
		}

		// Vérifier si le chapelet est réservé
		if ($chapelet->isReserved()) {
			return $this->json(['error' => 'Le chapelet est déjà réservé.'], 400);
		}

		// Récupérer les cartes SIM associées au chapelet
		$cartesSim = $carteSimRepo->findBy([
			'chapelet' => $chapelet,
			'reserved' => false,
		]);

		// Vérifier si toutes les 5 cartes SIM sont libres
		if (count($cartesSim) !== 5) {
			return $this->json(['error' => 'Le chapelet ne contient pas 5 cartes SIM libres.'], 400);
		}

		// Création des lignes de commande pour les cartes SIM
		foreach ($cartesSim as $carteSim) {
			$this->createLigneCommande($entityManager, $carteSim, $commande);
		}

		// Mise à jour du statut de la commande
		$this->updateCommande($commande, count($cartesSim));

		// Marquer le chapelet comme réservé
		$chapelet->setReserved(true);
		$chapelet->setSoldBy($this->getUser()?->getNomResponsable());
		$entityManager->persist($chapelet);

		// Enregistrer les modifications dans la base de données
		$entityManager->flush();

		return $this->json([
			'success' => 'Chapelet réservé, les cartes SIM associées ont été bien réservées.',
			'lastScan' => $scanDetailsPresenter->present($chapelet, $cartesSim),
		]);
	}

	private function createLigneCommande(EntityManagerInterface $entityManager, CarteSim $carteSim, Commande $commande): void
	{
		$ligneCommande = new LignesCommande();
		$ligneCommande->setCartesSims($carteSim);
		$ligneCommande->setSerialNumber($carteSim->getSerialNumber());
		$ligneCommande->setCommande($commande);
		$ligneCommande->setNumeroCommande($commande->getNumero());
		$ligneCommande->setPrixUnitaire($carteSim->getType()->getPrix());
		$ligneCommande->setTypeSim($carteSim->getType());

		// Marquer la carte SIM comme réservée
		$carteSim->setReserved(true);
		$carteSim->setPurchasedBy($commande->getUser());
		$carteSim->setUser($commande->getUser());
		$carteSim->setCanalVente('Vente via Application');
		$carteSim->setSoldBy($this->getUser()?->getNomResponsable());


		$entityManager->persist($ligneCommande);
		$entityManager->persist($carteSim);
	}

	private function updateCommande(Commande $commande, int $nbCartes): void
	{
		// Mise à jour de la quantité validée de la commande
		$commande->setQtevalidee($commande->getQtevalidee() + $nbCartes);

		// Vérifier si la commande est entièrement validée
		if ($commande->getQtevalidee() >= $commande->getQte()) {
			$commande->setStatus('validee');
		} else {
			$commande->setStatus('en_cours');
		}
	}

}
