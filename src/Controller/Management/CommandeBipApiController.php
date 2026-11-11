<?php

namespace App\Controller\Management;

use App\Entity\Commande;
use App\Repository\ChapeletRepository;
use App\Repository\CommandeRepository;
use App\Service\ChapeletCodeFormatValidator;
use App\Service\ChapeletScanDetailsPresenter;
use App\Service\CommercialWorkspace;
use App\Service\CommercialDeliverySummary;
use App\Service\OrderScanSelection;
use App\Repository\UserRepository;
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
	public function showBiperCommande(string $clientId, CommandeRepository $commandeRepo, Request $request): Response
	{
		$ids = OrderScanSelection::ids($request->query->all('orders'));
		$orders = $commandeRepo->findOpenScanSummariesByClientCode($clientId, $ids);
		if ($ids !== [] && count($orders) !== count($ids)) throw $this->createNotFoundException('Une commande sélectionnée n’est plus disponible pour ce client.');
		return $this->render('interfaces_admin/commandes_validation_api.html.twig', [
			'clientId' => $clientId,
			'initial_commandes' => $orders,
			'selected_order_ids' => $ids,
		]);
	}

	#[IsGranted('ROLE_ADMIN')]
	#[Route('/api/commandes/{clientId}', name: 'api_commandes_client', methods: ['GET'])]
	public function getCommandesClient(string $clientId, CommandeRepository $commandeRepo, Request $request): JsonResponse
	{
		return new JsonResponse($commandeRepo->findOpenScanSummariesByClientCode($clientId, OrderScanSelection::ids($request->query->all('orders'))));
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
    public function biperChaplet(Request $request, string $clientId, ChapeletRepository $chapeletRepo,
        ChapeletCodeFormatValidator $codeFormatValidator, ChapeletScanDetailsPresenter $scanDetailsPresenter,
        \App\Service\OrderPreparationService $preparation): JsonResponse
    {
        if (!$this->isCsrfTokenValid('prepare_order_'.$clientId, $request->headers->get('X-CSRF-TOKEN'))) { return $this->json(['error' => 'Le formulaire a expiré. Rouvrez le poste de scan.'], 403); }
        $data = json_decode($request->getContent(), true);
        $orderIds = OrderScanSelection::ids($data['orderIds'] ?? []);
        $code = isset($data['chapeletCode']) && is_scalar($data['chapeletCode']) ? $codeFormatValidator->normalize((string) $data['chapeletCode']) : null;
        if (!$code) { return $this->json(['error' => 'Le code chapelet est requis.'], 400); }
        $chapelet = $chapeletRepo->findOneBy(['codeChapelet' => $code]);
        if (!$chapelet) { return $this->json(['error' => 'Le chapelet est introuvable.'], 404); }
        try {
            $result = $preparation->scanChapelet($clientId, $chapelet, $this->getUser()?->getNomResponsable(), $orderIds);
            return $this->json(['success' => 'Chapelet enregistré sur la commande '.$result['order']->getNumero().'.', 'lastScan' => $scanDetailsPresenter->present($chapelet, $result['cards'])]);
        } catch (\DomainException $error) { return $this->json(['error' => $error->getMessage()], 409); }
    }
}
