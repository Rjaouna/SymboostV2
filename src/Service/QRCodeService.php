<?php
// src/Service/QRCodeService.php

namespace App\Service;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Color\Color;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class QRCodeService
{
	private UrlGeneratorInterface $urlGenerator;

	public function __construct(UrlGeneratorInterface $urlGenerator)
	{
		$this->urlGenerator = $urlGenerator;
	}

	/**
	 * Génère un QR code pour un utilisateur donné.
	 *
	 * @param int $userId ID de l'utilisateur
	 * @return string Contenu binaire de l'image PNG du QR code
	 */
	public function generateUserQRCode(int $userId): string
	{
		// Construire l'URL vers le profil de l'utilisateur
		$url = $this->urlGenerator->generate('advinced_biper_commande_comptoir', ['clientId' => $userId], UrlGeneratorInterface::ABSOLUTE_URL);

		// Générer le QR code
		$qrCode = new QrCode(data: $url, encoding: new Encoding('UTF-8'), errorCorrectionLevel: ErrorCorrectionLevel::High,
			size: 200, margin: 10, roundBlockSizeMode: RoundBlockSizeMode::Margin,
			backgroundColor: new Color(255, 255, 255), foregroundColor: new Color(0, 0, 0));
		$result = (new PngWriter())->write($qrCode);

		// Récupérer l'image en tant que données binaires
		return $result->getString();
	}
}
