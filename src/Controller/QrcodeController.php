<?php
// src/Controller/QRCodeController.php

namespace App\Controller;

use App\Service\QRCodeService;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

#[IsGranted('ROLE_USER')]
#[Route('/qrcode')]
class QrcodeController extends AbstractController
{
	private QRCodeService $qrCodeService;

	public function __construct(QRCodeService $qrCodeService)
	{
		$this->qrCodeService = $qrCodeService;
	}

	#[Route('/generate-qrcode/{id}', name: 'app_generate_qrcode', methods: ['GET'])]
	public function generateQRCode(int $id, UserRepository $userRepository, EntityManagerInterface $entityManager): Response
	{
		$user = $userRepository->find($id);

		if (!$user) {
			throw $this->createNotFoundException('Utilisateur non trouvé.');
		}

		$currentUser = $this->getUser();
		if (
			!$this->isGranted('ROLE_ADMIN')
			&& !$this->isGranted('ROLE_COMMERCIAL')
			&& (!$currentUser || $user->getId() !== $currentUser->getId())
		) {
			throw $this->createAccessDeniedException('Vous ne pouvez pas générer ce QR code.');
		}

		// Met à jour la ville si nécessaire
		$user->setVille('fr');
		$entityManager->persist($user);
		$entityManager->flush();


		// Générer le QR code via le service
		$qrCodeImage = $this->qrCodeService->generateUserQRCode($id);

		// Créer une réponse avec les headers appropriés pour le téléchargement
		return new Response($qrCodeImage, 200, [
			'Content-Type' => 'image/png',
			'Content-Disposition' => 'attachment; filename="qrcode-user-' . $id . '.png"',
		]);
	}
}
