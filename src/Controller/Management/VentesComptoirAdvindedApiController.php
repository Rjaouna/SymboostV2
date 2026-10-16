<?php

namespace App\Controller\Management;

use App\Entity\User;
use App\Entity\Usage;

use App\Entity\CarteSim;
use App\Entity\Commande;
use App\Entity\Limitation;
use Psr\Log\LoggerInterface;
use App\Entity\LignesCommande;
use Symfony\Component\Mime\Email;
use App\Repository\UserRepository;
use App\Repository\UsageRepository;
use App\Repository\SimTypeRepository;
use App\Form\ClientSelectAdvincedType;
use App\Repository\CarteSimRepository;
use App\Repository\ChapeletRepository;
use App\Repository\CommandeRepository;
use App\Repository\LimitationRepository;
use App\Service\ChapeletCodeFormatValidator;
use App\Service\ChapeletScanDetailsPresenter;
use App\Service\OrderNumberingService;
use App\Service\CommercialWorkspace;
use App\Service\CommercialDeliverySummary;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\LignesCommandeRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

#[IsGranted('ROLE_COMMERCIAL')]
class VentesComptoirAdvindedApiController extends AbstractController
{


	#[Route('/advinced/select-client', name: 'select_advinced_client')]
    public function selectClient(Request $request, CommercialWorkspace $workspace): Response
	{



        $form = $this->createForm(ClientSelectAdvincedType::class, null, ['client_query_builder' => fn () => $workspace->clientQuery($this->isGranted('ROLE_ADMIN') ? null : $this->getUser()->getUserIdentifier())]);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$selectedClient = $form->get('client')->getData();
			return $this->redirectToRoute('advinced_biper_commande_comptoir', ['clientId' => $selectedClient->getId()]);
		}

		return $this->render('interfaces_admin/advinced/select_client.html.twig', [
			'form' => $form->createView(),
		]);
	}

	#[Route('/commercial/advinced/select-client', name: 'select_advinced_client_for_commercial')]
    public function selectClientForCommercial(Request $request, CommercialWorkspace $workspace): Response
	{
        $form = $this->createForm(ClientSelectAdvincedType::class, null, ['client_query_builder' => fn () => $workspace->clientQuery($this->isGranted('ROLE_ADMIN') ? null : $this->getUser()->getUserIdentifier())]);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$selectedClient = $form->get('client')->getData();
			return $this->redirectToRoute('advinced_biper_commande_comptoir', ['clientId' => $selectedClient->getId()]);
		}

		return $this->render('interfaces_commercial/select_client.html.twig', [
			'form' => $form->createView(),
		]);
	}

	#[Route('/management/advinced/list/commande/comptoir/s45{clientId}214', name: 'advinced_biper_commande_comptoir')]
    public function showBiperCommande(string $clientId, UserRepository $userRepo, CommercialWorkspace $workspace, CommercialDeliverySummary $summaries): Response
	{


		$client = $userRepo->find($clientId);

        if (!$client) {
            throw $this->createNotFoundException('Client introuvable.');
        }
        $workspace->assertClientAccess($client);

		return $this->render('interfaces_admin/advinced/ventes_comptoir.html.twig', [
			'clientId' => $clientId,
			'client' => $client,
            'initial_sales' => $workspace->sales($client, $this->getUser()),
            'delivery_summary' => $summaries->forClient($client, $this->getUser()),
		]);
	}

	#[Route('/advinced/api/comptoir/{clientId}', name: 'advinced_api_comptoir', methods: ['POST'])]
	public function comptoirChaplet(
		CommandeRepository $commandeRepository,
		Request $request,
		string $clientId,
		CarteSimRepository $carteSimRepo,
		ChapeletRepository $chapeletRepo,
		EntityManagerInterface $entityManager,
		UserRepository $userRepo,
		UsageRepository $usageRepository,
		LimitationRepository $limitationRepository,
		MailerInterface $mailer,
		LoggerInterface $logger,
		ChapeletCodeFormatValidator $codeFormatValidator,
		ChapeletScanDetailsPresenter $scanDetailsPresenter,
        OrderNumberingService $orderNumbering,
        CommercialWorkspace $workspace,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('commercial_delivery_'.$clientId, $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Le formulaire a expiré. Rouvrez la livraison.'], 403);
        }
        $client = $userRepo->find($clientId);
        if (!$client) return $this->json(['error' => 'Client introuvable.'], 404);
        $assignedTour = $workspace->assertClientAccess($client);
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

		// Vérifier si le chapelet est réservé
		if ($chapelet->isReserved()) {
			return $this->json(['error' => 'Le chapelet est déjà réservé.'], 400);
		}

        $tournee = $assignedTour;
		if (!$tournee) {
			return $this->json(['error' => 'Aucune tournée associée au client.'], 404);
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

		// Étape 1 : Récupérer l'usage actuel de l'utilisateur
		$usage = $usageRepository->findOneBy([
			'user' => $client,
			'type' => $chapelet->getTypeCartes(),
		]);
		// Vérification pour le type "carteoffert"
		if ($chapelet->getTypeCartes()->getCode() === 'carteoffert') {
			// Si l'utilisateur a déjà utilisé une carte offerte
			if ($usage && $usage->getConsomation() >= ($chapelet->getTypeCartes()->getQuotaSimOffertes()) * 5) {
				return $this->json(['error' => 'Vous avez atteint le quota autorisé de ' . $chapelet->getTypeCartes()->getQuotaSimOffertes() . ' chapelets gratuits.'], 400);
			}
				$client->setDelivered(true); // Assurez-vous que l'entité User a cette propriété et méthode
				$client->setTournee(Null);
			if ($usage && $usage->getConsomation() == ((($chapelet->getTypeCartes()->getQuotaSimOffertes()) - 1)) * 5) {
				$client->setLastVisite(new \DateTimeImmutable());
				// Persister les modifications de l'entité User
				
				$entityManager->persist($client);
				$entityManager->flush();


				// Vérifiez si tous les clients sont livrés
				$allDelivered = true;
				foreach ($tournee->getClients() as $c) {
					if (!$c->isDelivered()) { // Assurez-vous que l'entité User a cette méthode
						$allDelivered = false;
						break;
					}
				}

				if ($allDelivered) {
					$tournee->setCompleted(true);
					$entityManager->persist($tournee);
				}

				$entityManager->flush();
				// Récupérer les informations supplémentaires
				$dateLivraison = (new \DateTimeImmutable())->format('d/m/Y'); // Date actuelle
				$nomClient = $client->getNomSociete(); // Assurez-vous que la méthode getNom() existe
				$nomCommercial = ($this->getUser()->getNomResponsable()); // Nom du commercial
				$nombreCartesLivrees = ($chapelet->getTypeCartes()->getQuotaSimOffertes()); // Nombre de cartes livrées
				
				// Composer l'email
				$email = (new Email())
					->from('service@sym-boost.com') // Remplacez par l'adresse de l'expéditeur
					->to('promobile59810@gmail.com') // Remplacez par l'adresse du destinataire
					->subject('Quota de Chapelets Atteint')
					->text(sprintf(
						"Le commercial %s a efféctué la livraison de %d chapelets offerts.\n\nDétails de la Livraison:\n- Date de Livraison: %s\n- Client Livré: %s\n- Nombre de Cartes Livrées: %d",
						$nomCommercial,
						$chapelet->getTypeCartes()->getQuotaSimOffertes(),
						$dateLivraison,
						$nomClient,
						$nombreCartesLivrees
					))
					->html(sprintf(
						'<p>Le commercial <strong>%s</strong> a efféctué la livraison de <strong>%d</strong> chapelets offerts.</p>
                    <h3>Détails de la Livraison:</h3>
                    <ul>
                        <li><strong>Date de Livraison:</strong> %s</li>
                        <li><strong>Client Livré:</strong> %s</li>
                        <li><strong>Nombre de chapelet Livré:</strong> %d</li>
                    </ul>',
						$nomCommercial,
						$chapelet->getTypeCartes()->getQuotaSimOffertes(),
						$dateLivraison,
						$nomClient,
						$nombreCartesLivrees
					));

				// Envoyer l'email
				try {
					$mailer->send($email);
				} catch (TransportExceptionInterface $e) {
					// Gérer l'exception (par exemple, enregistrer l'erreur dans les logs)
					// Vous pouvez également décider de ne pas bloquer l'utilisateur en cas d'échec de l'envoi de l'email
					$logger->error('Erreur lors de l\'envoi de l\'email: ' . $e->getMessage());
				}
			}
		}


		$currentUsage = $usage ? $usage->getConsomation() : 0;
		$additionalUsage = count($cartesSim); // Nombre de cartes SIM achetées
		$newUsage = $currentUsage + $additionalUsage;

		// Étape 2 : Récupérer les limitations pour le type de carte SIM
		$limitations = $limitationRepository->findBy(
			['typeCarte' => $chapelet->getTypeCartes()],
			['limite' => 'ASC']
		);

		// Étape 3 : Calculer le prix total en fonction des limitations
		$totalPrice = $this->calculateTotalPrice(
			$currentUsage,
			$additionalUsage,
			$limitations,
			$chapelet->getTypeCartes()->getPrix()
		);

		// Générer un nouveau numéro de commande
		$newCode = $orderNumbering->nextNumber();

		// Créer une nouvelle commande
		$commande = new Commande();
		$commande->setNumero($newCode);  // Attribuer le nouveau numéro de commande
		$commande->setCodeClient($client->getCodeClient());
		$commande->setSimType($chapelet->getTypeCartes()->getNom());
		$commande->setTypeSim($chapelet->getTypeCartes());
		$commande->setQte(count($cartesSim));
		$commande->setQtevalidee(count($cartesSim));
		$commande->setTotal($totalPrice); // Utiliser le prix total calculé
		$commande->setMontantHt($totalPrice); // Vous pouvez ajuster en fonction de la TVA
		$commande->setStatus('validee');
		$commande->setCanalVente(Commande::CANAL_TERRAIN);
		$soldByUser = $this->getUser();
		$commande->setSoldBy($soldByUser->getNomResponsable());
		$commande->setCreatedAt(new \DateTimeImmutable());
		$commande->setUser($client);

		$entityManager->persist($commande);

		// Création des lignes de commande pour les cartes SIM
		foreach ($cartesSim as $carteSim) {
			$this->createLigneCommande($entityManager, $carteSim, $commande, $client, $limitations, $currentUsage);
			$currentUsage++; // Incrémenter l'usage pour chaque carte SIM traitée
		}

		// Mettre à jour l'usage de l'utilisateur
		if ($usage) {
			$usage->setConsomation($newUsage);
		} else {
			$usage = new Usage();
			$usage->setUser($client);
			$usage->setType($chapelet->getTypeCartes());
			$usage->setConsomation($newUsage);
			$entityManager->persist($usage);
		}

		// Marquer le chapelet comme réservé
		$chapelet->setReserved(true);
		$soldByUser = $this->getUser();
		$chapelet->setSoldBy($soldByUser->getNomResponsable());
		$entityManager->persist($chapelet);

		// Enregistrer les modifications dans la base de données
		$entityManager->flush();

		return $this->json([
			'success' => 'Commande créée et chapelet réservé avec succès.',
			'lastScan' => $scanDetailsPresenter->present($chapelet, $cartesSim),
		]);
	}

	/**
	 * Fonction pour calculer le prix total en fonction des limitations
	 */
	private function calculateTotalPrice($currentUsage, $additionalUsage, $limitations, $defaultPrice)
	{
		$totalPrice = 0;
		$remainingUnits = $additionalUsage;
		$usage = $currentUsage;

		foreach ($limitations as $limitation) {
			if ($usage >= $limitation->getLimite()) {
				continue; // Passer si la limite est déjà atteinte
			}

			$unitsAtThisPrice = min($limitation->getLimite() - $usage, $remainingUnits);
			$totalPrice += $unitsAtThisPrice * $limitation->getPrix();

			$usage += $unitsAtThisPrice;
			$remainingUnits -= $unitsAtThisPrice;

			if ($remainingUnits <= 0) {
				break;
			}
		}

		// Appliquer le prix par défaut pour les unités restantes
		if ($remainingUnits > 0) {
			$totalPrice += $remainingUnits * $defaultPrice;
		}

		return $totalPrice;
	}

	private function createLigneCommande(
		EntityManagerInterface $entityManager,
		CarteSim $carteSim,
		Commande $commande,
		User $client,
		$limitations,
		$currentUsage
	): void {
		// Déterminer le prix unitaire pour cette carte SIM
		$prixUnitaire = $this->determinePrixUnitaire($currentUsage, $limitations, $carteSim->getType()->getPrix());
		$currentUsage++; // Incrémenter l'usage après chaque carte SIM

		$ligneCommande = new LignesCommande();
		$ligneCommande->setCartesSims($carteSim);
		$ligneCommande->setSerialNumber($carteSim->getSerialNumber());
		$ligneCommande->setCommande($commande);
		$ligneCommande->setNumeroCommande($commande->getNumero());
		$ligneCommande->setPrixUnitaire($prixUnitaire);
		$ligneCommande->setTypeSim($carteSim->getType());
		$ligneCommande->setCreatedAt(new \DateTimeImmutable());

		// Marquer la carte SIM comme réservée et l'associer au client
		$carteSim->setReserved(true);
		$carteSim->setPurchasedBy($client); // Associer la carte SIM au client
		$carteSim->setUser($client); // Associer le client à la carte SIM
		$carteSim->setCanalVente('Vente Terrain');
		$soldByUser = $this->getUser();
		$carteSim->setSoldBy($soldByUser->getNomResponsable());

		$entityManager->persist($ligneCommande);
		$entityManager->persist($carteSim);
	}

	/**
	 * Fonction pour déterminer le prix unitaire en fonction de l'usage actuel
	 */
	private function determinePrixUnitaire($usage, $limitations, $defaultPrice)
	{
		foreach ($limitations as $limitation) {
			if ($usage < $limitation->getLimite()) {
				return $limitation->getPrix();
			}
		}

		// Si aucune limitation ne s'applique, retourner le prix par défaut
		return $defaultPrice;
	}
}
