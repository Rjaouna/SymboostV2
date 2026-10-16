<?php

namespace App\Controller\InterfacesUsers;

use App\Entity\Commande;
use App\Entity\User;
use App\Repository\CommandeRepository;
use App\Repository\SimTypeRepository;
use App\Service\SimOrderAvailability;
use App\Service\SimUsageUpdater;
use App\Service\OrderNumberingService;
use App\Service\ResellerOrderWizard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted('ROLE_USER')]
#[Route('/user/commande')]
final class UserCommandeController extends AbstractController
{
	#[Route(name: 'user_app_commande_index', methods: ['GET'])]
	public function index(CommandeRepository $commandeRepository): Response
	{
		return $this->render('interfaces_users/commande/index.html.twig', [
			'commandes' => $commandeRepository->findBy(['user' => $this->getUser()]),
		]);
	}

	#[Route('/attente', name: 'user_app_commande_attente', methods: ['GET'])]
	public function attente(CommandeRepository $commandeRepository): Response
	{
		return $this->render('interfaces_users/commande/attente.html.twig', [
			'commandes' => $commandeRepository->findBy(['user' => $this->getUser(), 'status' => 'en_attente']),
		]);
	}

	#[Route('/encours', name: 'user_app_commande_encours', methods: ['GET'])]
	public function encours(CommandeRepository $commandeRepository): Response
	{
		return $this->render('interfaces_users/commande/encours.html.twig', [
			'commandes' => $commandeRepository->findBy(['user' => $this->getUser(), 'status' => 'en_cours']),
		]);
	}

	#[Route('/new', name: 'user_app_commande_new', methods: ['GET', 'POST'])]
	public function new(
		Request $request,
		EntityManagerInterface $entityManager,
		CommandeRepository $commandeRepository,
		SimTypeRepository $simTypeRepository,
		SimUsageUpdater $simUsageUpdater,
		SimOrderAvailability $availability,
		OrderNumberingService $orderNumbering,
		ResellerOrderWizard $wizard,
	): Response
	{
		$user = $this->getUser();
		if (!$user instanceof User) {
			// Si l'utilisateur n'est pas authentifié, renvoie une erreur ou redirige
			throw $this->createAccessDeniedException('Vous devez être connecté pour accéder à cette fonctionnalité.');
		}
		$codeClient = $user->getCodeClient();

		if (!$codeClient) {
			$this->addFlash('danger', 'Votre compte n\'est pas encore activé.');  // Message flash d'erreur
			return $this->redirectToRoute('app_syma_business');  // Rediriger vers une route appropriée
		}

		$simTypes = $simTypeRepository->findBy([], ['nom' => 'ASC']);
		$orderOptions = [];
		foreach ($simTypes as $simType) {
			if (!$availability->isOrderable($simType)) {
				continue;
			}

			$orderOptions[] = [
				'type' => $simType,
				'denomination' => $availability->getDenomination($simType),
				'remaining' => $availability->getRemainingChapelets($user, $simType),
			];
		}

		if ($request->isMethod('GET')) {
			return $this->render('interfaces_users/commande/new.html.twig', $wizard->context($request, $orderOptions));
		}

        $wizardMode = $request->request->getBoolean('_wizard');
        $reject = function (string $message, int $status = 422) use ($request, $wizardMode, $wizard, $orderOptions): Response {
            if ($wizardMode) {
                if ($request->isXmlHttpRequest()) {
                    return $this->json(['success' => false, 'message' => $message], $status);
                }
                return $this->render('interfaces_users/commande/new.html.twig', array_replace(
                    $wizard->context($request, $orderOptions), ['wizard_error' => $message]
                ), new Response(status: $status));
            }
            $this->addFlash('danger', $message);
            return $this->redirectToRoute('user_app_commande_new');
        };

		if (!$this->isCsrfTokenValid('create_sim_order', $request->request->getString('_token'))) {
			return $reject('Le formulaire a expiré. Veuillez réessayer.', 403);
		}

        if ($wizardMode) {
            if ($request->request->get('confirmed') !== '1') {
                return $reject('Confirmez le récapitulatif avant de valider la commande.');
            }
            try { $existingId = $wizard->confirmedOrder($request); }
            catch (\DomainException $error) { return $reject($error->getMessage(), 409); }
            if ($existingId !== null) {
                $existing = $commandeRepository->findOneBy(['id' => $existingId, 'user' => $user]);
                if (!$existing) return $reject('Cette commande n’est plus disponible.', 409);
                return $this->orderCreatedResponse($request, $existing);
            }
        }

		$simTypeId = $request->request->getInt('simType');
		$quantity = $request->request->getInt('quantity');
		$typeSim = $simTypeId > 0 ? $simTypeRepository->find($simTypeId) : null;

		if (!$typeSim) {
			return $reject('Sélectionnez un type de carte SIM disponible.');
		}

		if (!$availability->isOrderable($typeSim)) {
			return $reject(sprintf(
				'Le type « %s » n’est pas disponible pour les commandes revendeur.',
				$typeSim->getNom()
			));
		}

		$remaining = $availability->getRemainingChapelets($user, $typeSim);
		if ($quantity < 1 || $quantity > $remaining) {
			return $reject(sprintf(
				'Quantité invalide. Vous pouvez commander entre 1 et %d chapelet%s pour ce type.',
				$remaining,
				$remaining > 1 ? 's' : ''
			));
		}

		$prix = (float) str_replace(',', '.', (string) $typeSim->getPrix());

		// Générer un nouveau numéro de commande
		$newCode = $orderNumbering->nextNumber();
		//Vérifier combien de bonus utiliser 

		// Créer et persister la nouvelle commande
		$commande = new Commande();

		// Définir le numéro de la commande
		$commande->setNumero($newCode);

		// Associer l'utilisateur à la commande
		$commande->setUser($user);

		// Calculer la quantité totale (par exemple, quantity * 5)
		$commande->setQte($quantity * 5);

		// Calculer le montant total TTC (quantity * 5) * prix
		$totalTTC = ($quantity * 5) * $prix;
		$commande->setTotal($totalTTC);

		// Calculer le montant HT avec une TVA de 20%
		$montantHT = $totalTTC / 1.20;
		$commande->setMontantHt($montantHT);

		// Définir le statut de la commande
		$commande->setStatus('en_attente');
		$commande->setCanalVente(Commande::CANAL_CLIENT);

		// Définir le type de SIM
		$commande->setSimType($typeSim->getNom());
		$commande->setTypeSim($typeSim);

		// Définir le code client
		$commande->setCodeClient($codeClient);


		$entityManager->persist($commande);
		$simUsageUpdater->updateSimUsage($user, $typeSim, $quantity);
		$entityManager->flush();

        if ($wizardMode) $wizard->complete($request, (int) $commande->getId());
        return $this->orderCreatedResponse($request, $commande);
	}

    private function orderCreatedResponse(Request $request, Commande $commande): Response
    {
        $message = 'Commande créée avec succès. Elle est maintenant en attente de validation.';
        if ($request->request->getBoolean('_wizard') && $request->isXmlHttpRequest()) {
            return $this->json([
                'success' => true, 'message' => $message,
                'orderNumber' => $commande->getNumero(),
                'orderUrl' => $this->generateUrl('lignes_commande_show', ['numeroCommande' => $commande->getNumero()]),
                'ordersUrl' => $this->generateUrl('user_app_commande_attente'),
            ]);
        }

		$this->addFlash('success', $message);

		return $this->redirectToRoute('app_syma_business', [], Response::HTTP_SEE_OTHER);
	}



	// #[Route('/{id}', name: 'user_app_commande_show', methods: ['GET'])]
	// public function show(Commande $commande): Response
	// {
	// 	return $this->render('commande/show.html.twig', [
	// 		'commande' => $commande,
	// 	]);
	// }

}
