<?php

namespace App\Controller\InterfacesUsers;

use App\Entity\Commande;
use App\Entity\User;
use App\Repository\CommandeRepository;
use App\Repository\SimTypeRepository;
use App\Service\SimOrderAvailability;
use App\Service\SimUsageUpdater;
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
		SimOrderAvailability $availability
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
			return $this->render('interfaces_users/commande/new.html.twig', [
				'order_options' => $orderOptions,
			]);
		}

		if (!$this->isCsrfTokenValid('create_sim_order', $request->request->getString('_token'))) {
			$this->addFlash('danger', 'Le formulaire a expiré. Veuillez réessayer.');

			return $this->redirectToRoute('user_app_commande_new');
		}

		$simTypeId = $request->request->getInt('simType');
		$quantity = $request->request->getInt('quantity');
		$typeSim = $simTypeId > 0 ? $simTypeRepository->find($simTypeId) : null;

		if (!$typeSim) {
			$this->addFlash('danger', 'Sélectionnez un type de carte SIM disponible.');

			return $this->redirectToRoute('user_app_commande_new');
		}

		if (!$availability->isOrderable($typeSim)) {
			$this->addFlash('danger', sprintf(
				'Le type « %s » n’est pas disponible pour les commandes revendeur.',
				$typeSim->getNom()
			));

			return $this->redirectToRoute('user_app_commande_new');
		}

		$remaining = $availability->getRemainingChapelets($user, $typeSim);
		if ($quantity < 1 || $quantity > $remaining) {
			$this->addFlash('danger', sprintf(
				'Quantité invalide. Vous pouvez commander entre 1 et %d chapelet%s pour ce type.',
				$remaining,
				$remaining > 1 ? 's' : ''
			));

			return $this->redirectToRoute('user_app_commande_new');
		}

		$prix = (float) str_replace(',', '.', (string) $typeSim->getPrix());

		// Générer un nouveau numéro de commande
		$lastCommande = $commandeRepository->findOneBy([], ['id' => 'DESC']);
		$newCode = $lastCommande ? 'CDE_' . str_pad((int)substr($lastCommande->getNumero(), 4) + 1, 6, '0', STR_PAD_LEFT) : 'CDE_000001';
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

		$this->addFlash('success', 'Commande créée avec succès. Elle est maintenant en attente de validation.');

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
