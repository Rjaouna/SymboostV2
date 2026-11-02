<?php
// src/Controller/Management/CommandeBipController.php
namespace App\Controller\Management;

use App\Entity\CarteSim;
use App\Form\CommandeValidationType;
use App\Repository\CarteSimRepository;
use App\Repository\CommandeRepository;
use App\Service\OrderPreparationService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class CommandeBipController extends AbstractController
{
	#[Route('/management/biper/{clientId}/serial-number', name: 'biper_serial_number')]
	public function biperSerialNumber(
		Request $request,
		string $clientId,
		CarteSimRepository $carteSimRepo,
		CommandeRepository $commandeRepo,
        OrderPreparationService $preparation,
	): Response {

		$user = $this->getUser();
		$form = $this->createForm(CommandeValidationType::class);
		$form->handleRequest($request);
		$commandesClient = $commandeRepo->findBy(['code_client' => $clientId, 'status' => ['en_cours', 'en_attente']]); // Récupération de toutes les commandes du client

		if ($form->isSubmitted() && $form->isValid()) {
			$data = $form->getData();
			$serialNumber = $data['serial_Number'];

			// Vérification de la carte SIM et si elle a déjà été achetée
			$carteSim = $this->getCarteSim($carteSimRepo, $serialNumber);
			if (!$carteSim) {
				return $this->redirectToRoute('biper_serial_number', ['clientId' => $clientId]);
			}

			// Vérifiez si la carte SIM a déjà été réservée
			if ($carteSim->isReserved()) {
				$this->addFlash('primary', 'Cette carte SIM a déjà été réservée ou achetée.');
				return $this->redirectToRoute('biper_serial_number', ['clientId' => $clientId]);
			}

            try {
                $preparation->scanCard($clientId, $carteSim, $user?->getNomResponsable());
                $this->addFlash('success', 'Carte SIM enregistrée sur la commande.');
            } catch (\DomainException $error) { $this->addFlash('primary', $error->getMessage()); }
            return $this->redirectToRoute('biper_serial_number', ['clientId' => $clientId]);
		}

		// Retourner le rendu du template
		return $this->render('interfaces_admin/commandes_validation.html.twig', [
			'form' => $form->createView(),
			'commandesClient' => $commandesClient, // Liste des commandes du client
		]);
	}

	private function getCarteSim(CarteSimRepository $carteSimRepo, string $serialNumber): ?CarteSim
	{
		$carteSim = $carteSimRepo->findOneBy(['serialNumber' => $serialNumber]);
		if (!$carteSim) {
			$this->addFlash('primary', 'Carte SIM non trouvée.');
		}
		return $carteSim;
	}

}
