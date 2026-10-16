<?php

namespace App\Controller;

use App\Entity\Tournee;
use App\Entity\User;
use App\Form\TourneeType;
use App\Repository\CommercialRepository;
use App\Repository\TourneeRepository;
use App\Repository\UserRepository;
use App\Repository\ZoneRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use App\Service\DistanceCalculator;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/tournee')]
class TourneeController extends AbstractController
{

	#[Route('/', name: 'tournee_index', methods: ['GET'])]
	public function index(TourneeRepository $tourneeRepository, CommercialRepository $commercialRepository): Response
	{
		$user = $this->getUser();
		$tournees = [];

		if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN')) {
			// Administrateurs voient toutes les tournées
			$tournees = $tourneeRepository->findOpenTournees();
		} elseif ($this->isGranted('ROLE_COMMERCIAL')) {
			// Commerciaux voient uniquement leurs tournées
			$commercial = $commercialRepository->findOneBy(['email' => $user->getUserIdentifier()]);
			if ($commercial) {
				$tournees = $tourneeRepository->findOpenTournees($commercial);
			}
		} else {
			// Autres rôles ou non authentifié : liste vide ou redirection
			$tournees = [];
			// Optionnel : throw $this->createAccessDeniedException('Accès refusé');
		}
		return $this->render('tournee/index.html.twig', [
			'tournees' => $tournees,
		]);
	}

	#[Route('/new', name: 'tournee_new', methods: ['GET', 'POST'])]
	#[IsGranted('ROLE_ADMIN')]
	public function new(
		Request $request,
		EntityManagerInterface $entityManager,
		ZoneRepository $zoneRepository,
		CommercialRepository $commercialRepository,
		TourneeRepository $tourneeRepository,
	): Response
	{
		$tournee = new Tournee();
		$form = $this->createForm(TourneeType::class, $tournee);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			// Assigner automatiquement les clients à la tournée
			$zone = $tournee->getZone();
			$commercial = $tournee->getCommercial();

			if (!$zone || $zone->getStatut() !== null) {
				return $this->creationFailureResponse($request, 'Cette zone est déjà en cours de tournée.', Response::HTTP_CONFLICT, $zoneRepository, $commercialRepository, $tourneeRepository);
			}

			if (!$commercial || !$commercial->isCommercial()) {
				return $this->creationFailureResponse($request, 'Le commercial sélectionné n’est plus disponible.', Response::HTTP_UNPROCESSABLE_ENTITY, $zoneRepository, $commercialRepository, $tourneeRepository);
			}
			$clients = $entityManager->getRepository(User::class)->findBy(['codeZone' => $zone]);
			if (empty($clients)) {
				return $this->creationFailureResponse($request, 'Aucun client n’est rattaché à la zone sélectionnée.', Response::HTTP_UNPROCESSABLE_ENTITY, $zoneRepository, $commercialRepository, $tourneeRepository);
			}

			foreach ($clients as $client) {
				$tournee->addClient($client);
				$client->setDelivered(false);
			}
			$tournee->setStatus('pending');
			$zone->setStatut('encours');

			$entityManager->persist($zone);
			$entityManager->persist($tournee);
			$entityManager->flush();

			if ($this->isAjaxRequest($request)) {
				return $this->json(array_merge([
					'success' => true,
					'message' => sprintf('La tournée de la zone %s a été créée.', $zone->getNom()),
				], $this->newTourneeAjaxContext($zoneRepository, $commercialRepository, $tourneeRepository)));
			}

			$this->addFlash('success', sprintf('La tournée de la zone %s a été créée.', $zone->getNom()));

			return $this->redirectToRoute('tournee_index', [], Response::HTTP_SEE_OTHER);
		}

		if ($form->isSubmitted() && $this->isAjaxRequest($request)) {
			$context = $this->newTourneeContext($zoneRepository, $commercialRepository, $tourneeRepository);

			return $this->json([
				'success' => false,
				'message' => 'Vérifiez les informations de la tournée.',
				'form_html' => $this->renderView('tournee/_form.html.twig', array_merge($context, [
					'form' => $form->createView(),
				])),
				'active_tournees_html' => $this->renderView('tournee/_active_tournees.html.twig', $context),
				'can_create_tournee' => $context['can_create_tournee'],
				'creation_unavailable_reason' => $context['creation_unavailable_reason'],
			], Response::HTTP_UNPROCESSABLE_ENTITY);
		}

		$context = $this->newTourneeContext($zoneRepository, $commercialRepository, $tourneeRepository);

		return $this->render('tournee/new.html.twig', array_merge($context, [
			'tournee' => $tournee,
			'form' => $form->createView(),
		]));
	}

	/** @return array{active_tournees: array, can_create_tournee: bool, creation_unavailable_reason: string|null} */
	private function newTourneeContext(ZoneRepository $zoneRepository, CommercialRepository $commercialRepository, TourneeRepository $tourneeRepository): array
	{
		$availableZones = $zoneRepository->findBy(['statut' => null]);
		$availableCommercials = $commercialRepository->findBy(['isCommercial' => true]);
		$reason = null;

		if ($availableCommercials === []) {
			$reason = 'Aucun commercial n’est disponible. Ajoutez un commercial avant de créer une tournée.';
		} elseif ($availableZones === []) {
			$reason = 'Toutes les zones sont déjà en cours de tournée. Clôturez une tournée pour libérer sa zone.';
		}

		return [
			'active_tournees' => $tourneeRepository->findIncompleteTournees(),
			'can_create_tournee' => $reason === null,
			'creation_unavailable_reason' => $reason,
		];
	}

	/** @return array{form_html: string, active_tournees_html: string, can_create_tournee: bool, creation_unavailable_reason: string|null} */
	private function newTourneeAjaxContext(ZoneRepository $zoneRepository, CommercialRepository $commercialRepository, TourneeRepository $tourneeRepository): array
	{
		$context = $this->newTourneeContext($zoneRepository, $commercialRepository, $tourneeRepository);
		$form = $this->createForm(TourneeType::class, new Tournee());

		return [
			'form_html' => $this->renderView('tournee/_form.html.twig', array_merge($context, [
				'form' => $form->createView(),
			])),
			'active_tournees_html' => $this->renderView('tournee/_active_tournees.html.twig', $context),
			'can_create_tournee' => $context['can_create_tournee'],
			'creation_unavailable_reason' => $context['creation_unavailable_reason'],
		];
	}

	private function creationFailureResponse(Request $request, string $message, int $status, ZoneRepository $zoneRepository, CommercialRepository $commercialRepository, TourneeRepository $tourneeRepository): Response
	{
		if ($this->isAjaxRequest($request)) {
			return $this->json(array_merge([
				'success' => false,
				'message' => $message,
			], $this->newTourneeAjaxContext($zoneRepository, $commercialRepository, $tourneeRepository)), $status);
		}

		$this->addFlash('warning', $message);

		return $this->redirectToRoute('tournee_new', [], Response::HTTP_SEE_OTHER);
	}

	private function isAjaxRequest(Request $request): bool
	{
		return $request->isXmlHttpRequest() || str_contains((string) $request->headers->get('Accept'), 'application/json');
	}

	#[Route('/{id}/livrer', name: 'tournee_livrer', methods: ['POST'])]
	public function livrer(Request $request, Tournee $tournee, EntityManagerInterface $entityManager): Response
	{
		$this->denyAccessUnlessCanManageTournee($tournee);

		$clientId = $request->request->get('client_id');
		$csrfToken = $request->request->get('_csrf_token');

		if (!$this->isCsrfTokenValid('livrer_tournee', $csrfToken)) {
			throw $this->createAccessDeniedException('Jeton CSRF invalide.');
		}

		$client = $entityManager->getRepository(User::class)->find($clientId);
		if (!$client || !$tournee->getClients()->contains($client)) {
			$this->addFlash('error', 'Client invalide.');
			return $this->redirectToRoute('tournee_show', ['id' => $tournee->getId()]);
		}

		// A completed delivery is also the client's latest commercial visit.
		$client->setDelivered(true);
		$client->setLastVisite(new \DateTimeImmutable());
		$client->setTournee(null);
		$entityManager->persist($client);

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

		$this->addFlash('success', 'Livraison enregistrée avec succès.');
		return $this->redirectToRoute('tournee_index');
	}

	#[Route('/tournee/{id}', name: 'tournee_show', methods: ['GET'])]
	public function show(Tournee $tournee, DistanceCalculator $distanceCalculator): Response
	{
		$this->denyAccessUnlessCanManageTournee($tournee);

		$userLatitude = $this->getUser()->getLatitude();
		$userLongitude = $this->getUser()->getLongitude();
		$canCalculateDistance = $userLatitude !== null && $userLongitude !== null;

		$clients = $tournee->getClients()->toArray();

		foreach ($clients as $client) {
			if ($canCalculateDistance && $client->getLatitude() !== null && $client->getLongitude() !== null) {
				$distance = $distanceCalculator->calculateDistance(
					$userLatitude,
					$userLongitude,
					$client->getLatitude(),
					$client->getLongitude()
				);
				$client->setDistanceFromUser($distance);
			} else {
				$client->setDistanceFromUser(null);
			}
		}

		// Tri par distance croissante
		usort($clients, function ($a, $b) {
			return ($a->getDistanceFromUser() ?? INF) <=> ($b->getDistanceFromUser() ?? INF);
		});

		return $this->render('tournee/show.html.twig', [
			'tournee' => $tournee,
			'clients' => $clients,
			'hasCurrentPosition' => $canCalculateDistance,
		]);
	}

	#[Route('/tournee/{id}/delete', name: 'tournee_delete', methods: ['POST'])]
	public function delete(Tournee $tournee, Request $request, EntityManagerInterface $entityManager, MailerInterface $mailer): Response
	{
		$this->denyAccessUnlessCanManageTournee($tournee);

		$submittedToken = $request->request->get('_token');

		// Vérifie la validité du jeton CSRF
		if ($this->isCsrfTokenValid('delete' . $tournee->getId(), $submittedToken)) {
			if ($tournee->getStatus() === 'closed') {
				$this->addFlash('info', 'Cette tournée est déjà clôturée.');
				return $this->redirectToRoute('tournee_index');
			}

			// Vérifie si la tournée est complétée
			if ($tournee->isCompleted()) {
				$zone = $tournee->getZone();
				$zone->setStatut(null);
				$entityManager->persist($zone);
				// Keep completed tours so commercial activity counts survive closure.
				$tournee->setStatus('closed');
				$entityManager->persist($tournee);
				$entityManager->flush();
				// Envoi de l'email
				$email = (new Email())
					->from('service@sym-boost.com') // Adresse de l'expéditeur
					->to('promobile59810@gmail.com') // Adresse du destinataire
					->subject('Tournée efféctuée et clutorée')
					->html(
						'<p>Bonjour,</p>' .
							'<p>La tournée de la <strong>Zone  ' . $tournee->getZone()->getNom() . '</strong> a été efféctuée et cloturée avec succès.</p>' .
							'<p><strong>Zone :</strong> ' . $tournee->getZone()->getNom() . '</p>' .
							'<p><strong>Commercial :</strong> ' . $tournee->getCommercial()->getNom() . '</p>' .
							'<p>Cordialement,</p>' .
							'<p>L\'équipe de gestion</p>'
					);


				try {
					$mailer->send($email);
					$this->addFlash('success', 'La tournée a été cloturée avec succès. Un email de notification a été envoyé.');
				} catch (\Exception $e) {
					$this->addFlash('error', 'La tournée a été cloturée, mais l\'email de notification n\'a pas pu être envoyé.');
				}
			} else {
				$this->addFlash('error', 'Impossible de cloturer la tournée car elle n\'est pas complétée.');
			}
		} else {
			$this->addFlash('error', 'Jeton de sécurité invalide. La suppression a échoué.');
		}


		return $this->redirectToRoute('tournee_index');
	}

	private function denyAccessUnlessCanManageTournee(Tournee $tournee): void
	{
		if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN')) {
			return;
		}

		$user = $this->getUser();
		if (!$user || $tournee->getCommercial()?->getEmail() !== $user->getUserIdentifier()) {
			throw $this->createAccessDeniedException('Vous ne pouvez pas accéder à cette tournée.');
		}
	}
}
