<?php

namespace App\Controller\api;

use App\Entity\User;
use App\Entity\SimType;
use App\Service\ResellerQuotaSummary;
use App\Repository\CarteSimRepository;
use App\Repository\UserRepository;
use App\Repository\SimTypeRepository;
use App\Repository\CommandeRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class UserInformations extends AbstractController
{
	private SerializerInterface $serializer;

	public function __construct(SerializerInterface $serializer)
	{
		$this->serializer = $serializer;
	}

	#[Route('/api/user', name: 'api_user_information', methods: ['GET'])]
	#[IsGranted('ROLE_USER')]
	public function getUserInformation(): JsonResponse
	{
		// Récupère l'utilisateur connecté
		$user = $this->getUser();

		if (!$user instanceof User) {
			return new JsonResponse(['error' => 'User not found'], JsonResponse::HTTP_UNAUTHORIZED);
		}

		// Serialize user data
		$data = $this->serializer->serialize($user, 'json', ['groups' => 'user_info']);

		return new JsonResponse($data, JsonResponse::HTTP_OK, [], true); // true indicates that the response is already JSON
	}

	#[Route('/api/user/quota', name: 'api_reseller_quota', methods: ['GET'])]
	#[IsGranted('ROLE_USER')]
	public function getQuota(ResellerQuotaSummary $summary): JsonResponse
	{
		$user = $this->getUser();
		if (!$user instanceof User || $user->getType() !== 'Revendeur' || $this->isGranted('ROLE_COMMERCIAL')) {
			throw $this->createAccessDeniedException();
		}

		return $this->json($summary->forUser($user), 200, ['Cache-Control' => 'private, no-store']);
	}

	#[Route('/api/users', name: 'api_users_list', methods: ['GET'])]
	#[IsGranted('ROLE_ADMIN')]
	public function getUsersList(UserRepository $user): JsonResponse
	{
		// Récupère tous les utilisateurs
		$users = $user->findAll();

		// Vérifie si des utilisateurs existent
		if (empty($users)) {
			return new JsonResponse(['error' => 'No users found'], JsonResponse::HTTP_NOT_FOUND);
		}

		// Serialize user data
		$data = $this->serializer->serialize($users, 'json', ['groups' => 'user_info']);

		return new JsonResponse($data, JsonResponse::HTTP_OK, [], true); // true indique que la réponse est déjà en JSON
	}

	#[Route('/api/users/count/no-code-client', name: 'api_users_count_no_code_client', methods: ['GET'])]
	#[IsGranted('ROLE_ADMIN')]
	public function getUsersCountWithoutCodeClientApi(UserRepository $user): JsonResponse
	{
		return new JsonResponse(['count' => $user->countPendingResellers()], JsonResponse::HTTP_OK);
	}

	#[Route('/api/dashboard/quotas', name: 'api_dashboard_quota_distribution', methods: ['GET'])]
	#[IsGranted('ROLE_ADMIN')]
	public function getQuotaDistribution(UserRepository $userRepository): JsonResponse
	{
		$counts = [];
		foreach ($userRepository->countResellersByQuota() as $row) {
			if ($row['quota'] !== null) {
				$counts[$row['quota']] = (int) $row['count'];
			}
		}

		return new JsonResponse(['counts' => $counts]);
	}

	#[Route('/api/dashboard/clients-connectes', name: 'api_dashboard_online_clients', methods: ['GET'])]
	#[IsGranted('ROLE_ADMIN')]
	public function getOnlineClients(UserRepository $userRepository): JsonResponse
	{
		$clients = $userRepository->findRecentlyActiveResellers(new \DateTimeImmutable('-10 minutes'));

		return new JsonResponse([
			'count' => count($clients),
			'clients' => array_map(static function (User $client): array {
				$name = $client->getNomSociete() ?: $client->getNomResponsable();

				return [
					'name' => $name,
					'responsible' => $client->getNomResponsable(),
					'clientCode' => $client->getCodeClient(),
				];
			}, $clients),
		]);
	}

	#[Route('/api/commandes/statistiques', name: 'api_commandes_statistics', methods: ['GET'], priority: 10)]
	#[IsGranted('ROLE_ADMIN')]
	public function getCommandesStatistics(CommandeRepository $commandeRepo): JsonResponse
	{
		// Récupère toutes les commandes
		$commandes = $commandeRepo->findAll();

		// Filtrer les commandes validées uniquement
		$commandesValidees = array_filter($commandes, function ($commande) {
			return $commande->getStatus() === 'validee';
		});

		// Regrouper les commandes par type de carte SIM
		$carteSimCounts = array_reduce($commandesValidees, function ($acc, $commande) {
            foreach ($commande->getPreparationLines() as $line) {
                $label = $line['type']->getNom();
                $acc[$label] = ($acc[$label] ?? 0) + $line['validated'];
            }
			return $acc;
		}, []);

		// Préparer les données du graphique
		$labels = array_keys($carteSimCounts);
		$data = array_values($carteSimCounts);

		return new JsonResponse([
			'labels' => $labels,
			'data' => $data,
		], JsonResponse::HTTP_OK);
	}

	#[Route('/api/cartes-sim/stock-par-type', name: 'api_cartes_sim_stock_by_type', methods: ['GET'])]
	#[IsGranted('ROLE_ADMIN')]
	public function getCarteSimStockByType(
		CarteSimRepository $carteSimRepository,
		SimTypeRepository $simTypeRepository,
	): JsonResponse
	{
		$stockCounts = [];
		foreach ($carteSimRepository->countByType() as $stock) {
			$typeCode = $stock['typeCode'] ?? null;
			if ($typeCode !== null) {
				$stockCounts[$typeCode] = (int) ($stock['count'] ?? 0);
			}
		}

		$simTypes = $simTypeRepository->findAll();
		usort(
			$simTypes,
			static fn (SimType $first, SimType $second): int => strnatcasecmp(
				(string) $first->getNom(),
				(string) $second->getNom(),
			),
		);

		return new JsonResponse([
			'labels' => array_map(
				static fn (SimType $simType): string => (string) $simType->getNom(),
				$simTypes,
			),
			'data' => array_map(
				static fn (SimType $simType): int => $stockCounts[$simType->getCode()] ?? 0,
				$simTypes,
			),
		]);
	}


	#[Route('/users/count/no-code-client', name: 'users_count_no_code_client', methods: ['GET'])]
	#[IsGranted('ROLE_ADMIN')]
	public function getUsersCountWithoutCodeClient(UserRepository $user): Response
	{
		$users = $user->findBy([
			'type' => 'Revendeur',
			'codeClient' => null,
		]);
		return $this->render('interfaces_admin/users_count_no_code_client/index.html.twig', [
			'users' => $users
		]);
	}



}
