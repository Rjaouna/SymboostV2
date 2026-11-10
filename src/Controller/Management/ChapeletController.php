<?php

namespace App\Controller\Management;

use App\Entity\Chapelet;
use App\Entity\CarteSim;
use App\Entity\SimType;
use App\Repository\ChapeletRepository;
use App\Repository\CarteSimRepository;
use App\Repository\SimTypeRepository;
use App\Service\ChapeletCodeFormatValidator;
use App\Service\ChapeletScanDetailsPresenter;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class ChapeletController extends AbstractController
{
	private const RECENT_SCAN_LIMIT = 20;

	// Méthode pour afficher le formulaire de scan du chapelet
	#[Route('/scan-chapelet', name: 'scan_chapelet')]
	public function scanChapeletView(
		SimTypeRepository $simTypeRepository,
		ChapeletRepository $chapeletRepository,
	): Response
	{
		$simTypes = $simTypeRepository->findAll();
		$recentChapelets = $chapeletRepository->findBy(
			[],
			['createdAt' => 'DESC', 'id' => 'DESC'],
			self::RECENT_SCAN_LIMIT,
		);

		return $this->render('chapelet/scan.html.twig', [
			'simTypes' => $simTypes,
			'recentChapelets' => $recentChapelets,
			'recentScanLimit' => self::RECENT_SCAN_LIMIT,
		]);
	}

	// Méthode API pour traiter le scan du chapelet
	#[Route('/api/scan-chapelet', name: 'api_scan_chapelet', methods: ['POST'])]
	public function scanChapelet(
		Request $request,
		ChapeletRepository $chapeletRepository,
		CarteSimRepository $carteSimRepository,
		SimTypeRepository $simTypeRepository,
		EntityManagerInterface $entityManager,
		ChapeletCodeFormatValidator $codeFormatValidator,
		ChapeletScanDetailsPresenter $scanDetailsPresenter,
	): JsonResponse {
		if (!$this->isCsrfTokenValid('scan_stock', $request->headers->get('X-CSRF-TOKEN'))) {
			return new JsonResponse(['error' => 'Le formulaire a expiré. Rouvrez le scanner.'], Response::HTTP_FORBIDDEN);
		}
		$data = json_decode($request->getContent(), true);
		$rawCodeChapelet = is_array($data) ? ($data['codeChapelet'] ?? null) : null;
		$codeChapelet = is_scalar($rawCodeChapelet) ? $codeFormatValidator->normalize((string) $rawCodeChapelet) : '';

		if (!$codeChapelet) {
			return new JsonResponse(['error' => 'Le code du chapelet est requis.'], JsonResponse::HTTP_BAD_REQUEST);
		}
		try {
			$codeFormatValidator->validate($codeChapelet);
		} catch (\InvalidArgumentException $exception) {
			return new JsonResponse(
				['error' => $exception->getMessage()],
				JsonResponse::HTTP_BAD_REQUEST
			);
		}


		// Vérifier si le chapelet existe déjà
		$existingChapelet = $chapeletRepository->findOneBy(['codeChapelet' => $codeChapelet]);

		if ($existingChapelet) {
			return new JsonResponse(['message' => 'Ce chapelet existe déjà dans la base de données.'], JsonResponse::HTTP_CONFLICT);
		}

		// Récupération du type de carte
		$typeCarteId = is_array($data) ? ($data['typeCarteId'] ?? null) : null;
		if ($typeCarteId) {
			$simType = $simTypeRepository->find($typeCarteId);
			if ($simType) {
				// Le type de carte est valide
			} else {
				return new JsonResponse(['error' => 'Type de carte invalide.'], JsonResponse::HTTP_BAD_REQUEST);
			}
		} else {
			return new JsonResponse(['error' => 'Le type de carte est requis.'], JsonResponse::HTTP_BAD_REQUEST);
		}

		try {
			[$chapelet, $cartesSim] = $entityManager->wrapInTransaction(function () use ($entityManager, $simType, $codeChapelet, $carteSimRepository, $codeFormatValidator): array {
				// Serialize stock creation with edits to the type's conditioning.
				$entityManager->refresh($simType, LockMode::PESSIMISTIC_READ);
				if ($format = $simType->getChapeletCodeFormat()) $entityManager->refresh($format, LockMode::PESSIMISTIC_READ);
				$codeFormatValidator->validateForType($codeChapelet, $simType);
				$chapelet = (new Chapelet())->setCodeChapelet($codeChapelet)->setReserved(false)->setTypeCartes($simType);
				$entityManager->persist($chapelet);
				$cartesSim = [];
				for ($i = 0; $i < $chapelet->getCardsPerBundle(); $i++) {
					$uniqueSerialNumber = $this->generateUniqueSerialNumber($carteSimRepository);
					if (!$uniqueSerialNumber) {
						throw new \RuntimeException('Impossible de générer un numéro de série unique.');
					}
					$carteSim = (new CarteSim())->setSerialNumber($uniqueSerialNumber)->setReserved(false)->setType($simType)->setChapelet($chapelet);
					$entityManager->persist($carteSim);
					$cartesSim[] = $carteSim;
				}
				return [$chapelet, $cartesSim];
			});
		} catch (\InvalidArgumentException $error) {
			return new JsonResponse(['error' => $error->getMessage()], Response::HTTP_BAD_REQUEST);
		} catch (UniqueConstraintViolationException) {
			return new JsonResponse(['error' => 'Ce code existe déjà. Vérifiez le dernier scan avant de réessayer.'], JsonResponse::HTTP_CONFLICT);
		}

		// Retourner une réponse JSON
		return new JsonResponse([
			'message' => 'Chapelet et cartes créés avec succès.',
			'lastScan' => $scanDetailsPresenter->present($chapelet, $cartesSim),
			'chapelet' => [
				'id' => $chapelet->getId(),
				'codeChapelet' => $chapelet->getCodeChapelet(),
				'type' => [
					'nom' => $simType->getNom(),
					'code' => $simType->getCode(),
				],
				'cardCount' => count($cartesSim),
				'createdAt' => ($chapelet->getCreatedAt() ?? new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
			],
			'cartes' => array_map(function (CarteSim $carteSim) {
				return [
					'id' => $carteSim->getId(),
					'serialNumber' => $carteSim->getSerialNumber(),
				];
			}, $cartesSim),
		], JsonResponse::HTTP_CREATED);
	}

	// Fonction pour générer un numéro de série unique de 19 chiffres
	private function generateUniqueSerialNumber(CarteSimRepository $carteSimRepository): ?string
	{
		$attempts = 0;
		$maxAttempts = 10;

		do {
			$serialNumber = $this->generateRandomNumber(19);

			$existingCarteSim = $carteSimRepository->findOneBy(['serialNumber' => $serialNumber]);

			if (!$existingCarteSim) {
				return $serialNumber;
			}

			$attempts++;
		} while ($attempts < $maxAttempts);

		return null; // Retourne null si un numéro unique n'a pas pu être généré après plusieurs tentatives
	}

	// Fonction pour générer un nombre aléatoire de N chiffres
	private function generateRandomNumber(int $length): string
	{
		$digits = '0123456789';
		$number = '';
		for ($i = 0; $i < $length; $i++) {
			$number .= $digits[rand(0, 9)];
		}
		return $number;
	}
}
