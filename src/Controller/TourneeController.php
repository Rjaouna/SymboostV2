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
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use App\Email\ManagedMailer;
use Symfony\Component\Mime\Email;
use App\Service\DistanceCalculator;
use App\Service\CommercialVisitCompletion;
use App\Service\TourVisitWithoutSale;
use App\Service\CommercialDeliverySummary;
use App\Service\{TourneeLifecycle, TourneeOverview};
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/tournee')]
class TourneeController extends AbstractController
{
    #[Route('/{id}/visite-sans-vente', name: 'tournee_visit_without_sale', methods: ['POST'], requirements: ['id' => '\\d+'])]
    public function visitWithoutSale(Tournee $tournee, Request $request, TourVisitWithoutSale $visits): Response
    {
        $this->denyAccessUnlessCanManageTournee($tournee);
        if (!$this->isCsrfTokenValid('visit_without_sale_'.$tournee->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
        try {
            $visits->finish($tournee, $request->request->getInt('client_id'), $request->request->getString('reason'), $request->request->getString('comment'));
            $this->addFlash('success', 'Visite sans vente enregistrée.');
        } catch (\DomainException $error) {
            $this->addFlash('error', $error->getMessage());
        }
        return $this->redirectToRoute('tournee_show', ['id' => $tournee->getId()], 303);
    }

    #[Route('/{id}/recapitulatif', name: 'tournee_recap', methods: ['GET'], requirements: ['id' => '\\d+'])]
    public function recap(Tournee $tournee, EntityManagerInterface $manager): Response
    {
        $this->denyAccessUnlessCanManageTournee($tournee);
        $rows = $manager->getConnection()->fetchAllAssociative('SELECT client_name, company_name, client_code, visited, visited_at, visit_reason, visit_comment FROM tournee_client_history WHERE tournee_id = ? ORDER BY visited_at DESC, client_name', [$tournee->getId()]);
        return $this->render('tournee/_recap.html.twig', ['tournee' => $tournee, 'rows' => $rows, 'reasons' => TourVisitWithoutSale::REASONS]);
    }

	#[Route('/', name: 'tournee_index', methods: ['GET'])]
	public function index(TourneeRepository $tourneeRepository, CommercialRepository $commercialRepository, TourneeOverview $overview, \App\Service\CommercialAccess $access): Response
	{
		if ($this->isGranted('ROLE_COMMERCIAL')) $access->require('tournees');
		$user = $this->getUser();
		$tournees = [];
		$commercialMetrics = null;

		if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN')) {
			// Administrateurs voient toutes les tournées
			$tournees = $overview->tours();
		} elseif ($this->isGranted('ROLE_COMMERCIAL')) {
			// Commerciaux voient uniquement leurs tournées
			$commercial = $commercialRepository->findOneBy(['email' => $user->getUserIdentifier()]);
			$commercialMetrics = ['active' => 0, 'totalClients' => 0, 'visited' => 0, 'toVisit' => 0];
			if ($commercial) {
				$tournees = $overview->tours($commercial->getId());
				$commercialMetrics = $this->commercialMetrics($tournees);
			}
		} else {
			// Autres rôles ou non authentifié : liste vide ou redirection
			$tournees = [];
			// Optionnel : throw $this->createAccessDeniedException('Accès refusé');
		}
		return $this->render('tournee/index.html.twig', [
			'tournees' => $tournees,
			'tour_metrics' => $this->isGranted('ROLE_ADMIN') ? $overview->metrics() : null,
			'pending_tours' => $this->isGranted('ROLE_ADMIN') ? $overview->awaitingClosure() : [],
			'commercial_metrics' => $commercialMetrics,
		]);
	}

    #[Route('/closed-live', name: 'tournee_closed_live', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function closedLive(TourneeOverview $overview): JsonResponse
    {
        $pending = $overview->awaitingClosure();
        return $this->json([
            'count' => count($pending),
            'html' => $this->renderView('tournee/_closed_list.html.twig', ['pending_tours' => $pending]),
        ], Response::HTTP_OK, ['Cache-Control' => 'private, no-store']);
    }

	#[Route('/commercial-live', name: 'tournee_commercial_live', methods: ['GET'])]
	public function commercialLive(CommercialRepository $commercialRepository, TourneeOverview $overview): JsonResponse
	{
		$this->denyUnlessCommercial();
		$commercial = $commercialRepository->findOneBy(['email' => $this->getUser()?->getUserIdentifier()]);
		$tournees = $commercial ? $overview->tours($commercial->getId()) : [];
		$metrics = $this->commercialMetrics($tournees);

		return $this->json([
			'count' => count($tournees),
			'snapshot' => $this->renderView('tournee/_commercial_live_snapshot.html.twig', [
				'tournees' => $tournees,
				'commercial_metrics' => $metrics,
			]),
		], Response::HTTP_OK, ['Cache-Control' => 'private, no-store']);
	}

	#[Route('/commercial-count', name: 'tournee_commercial_count', methods: ['GET'])]
	public function commercialCount(CommercialRepository $commercialRepository, TourneeRepository $tourneeRepository): JsonResponse
	{
		$this->denyUnlessCommercial();
		$commercial = $commercialRepository->findOneBy(['email' => $this->getUser()?->getUserIdentifier()]);

		return $this->json([
			'count' => $commercial ? $tourneeRepository->countOpenByCommercial($commercial->getId()) : 0,
		], Response::HTTP_OK, ['Cache-Control' => 'private, no-store']);
	}

	private function denyUnlessCommercial(): void
	{
		if ($this->getUser() instanceof \App\Entity\User && !$this->getUser()->hasCommercialModule('tournees')) {
			throw $this->createAccessDeniedException('Le module tournées ne vous est pas attribué.');
		}
		if (!$this->isGranted('ROLE_COMMERCIAL') || $this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN')) {
			throw $this->createAccessDeniedException('Cette actualisation est réservée à l’espace commercial.');
		}
	}

	private function commercialMetrics(array $tournees): array
	{
		$metrics = ['active' => 0, 'totalClients' => 0, 'visited' => 0, 'toVisit' => 0];
		foreach ($tournees as $tour) {
			$remaining = (int) ($tour['clients'] ?? 0);
			$visited = (int) ($tour['visited'] ?? 0);
			$metrics['active'] += empty($tour['completed']) ? 1 : 0;
			$metrics['totalClients'] += (int) ($tour['totalClients'] ?? ($remaining + $visited));
			$metrics['visited'] += $visited;
			$metrics['toVisit'] += $remaining;
		}

		return $metrics;
	}

	#[Route('/historique', name: 'tournee_history', methods: ['GET'])]
	public function history(Request $request, EntityManagerInterface $manager, CommercialRepository $commercialRepository): Response
	{
		$isAdministrator = $this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN');
		if (!$isAdministrator && !$this->isGranted('ROLE_COMMERCIAL')) {
			throw $this->createAccessDeniedException('L’historique des tournées est réservé à l’administration et aux commerciaux.');
		}
		if (!$isAdministrator && $this->getUser() instanceof User && !$this->getUser()->hasCommercialModule('tournees')) {
			throw $this->createAccessDeniedException('Le module tournées ne vous est pas attribué.');
		}

		$commercialId = null;
		if (!$isAdministrator) {
			$commercial = $commercialRepository->findOneBy(['email' => $this->getUser()?->getUserIdentifier()]);
			if (!$commercial) throw $this->createAccessDeniedException('Aucun profil commercial n’est associé à ce compte.');
			$commercialId = $commercial->getId();
		}

		$search = mb_substr(trim($request->query->getString('q')), 0, 100);
		$status = $request->query->getString('status');
		if (!in_array($status, ['', 'completed', 'cancelled'], true)) $status = '';
		$pageSize = 12;
		$page = max(1, $request->query->getInt('page', 1));
		$params = [];
		$conditions = ["t.status = 'closed'"];

		if ($commercialId !== null) {
			$conditions[] = 't.commercial_id = :commercial_id';
			$params['commercial_id'] = $commercialId;
		}
		if ($status === 'completed') $conditions[] = 't.completed = 1';
		if ($status === 'cancelled') $conditions[] = 't.completed = 0';
		if ($search !== '') {
			$searchConditions = ["LOWER(z.nom) LIKE :search_zone", "LOWER(c.nom) LIKE :search_commercial", "LOWER(COALESCE(h.client_name, '')) LIKE :search_client", "LOWER(COALESCE(h.company_name, '')) LIKE :search_company", "LOWER(COALESCE(h.client_code, '')) LIKE :search_code", "LOWER(COALESCE(h.city, '')) LIKE :search_city"];
			$needle = '%'.mb_strtolower($search).'%';
			foreach (['zone', 'commercial', 'client', 'company', 'code', 'city'] as $field) $params['search_'.$field] = $needle;
			$tourIdSearch = ltrim($search, '#');
			if ($tourIdSearch !== '' && ctype_digit($tourIdSearch)) {
				$searchConditions[] = 't.id = :search_tour_id';
				$params['search_tour_id'] = (int) $tourIdSearch;
			}
			$conditions[] = '('.implode(' OR ', $searchConditions).')';
		}
		$where = implode(' AND ', $conditions);
		$connection = $manager->getConnection();
		$joins = "FROM tournee t
			INNER JOIN zone z ON z.id = t.zone_id
			INNER JOIN commercial c ON c.id = t.commercial_id
			LEFT JOIN tournee_client_history h ON h.tournee_id = t.id
			LEFT JOIN (
				SELECT field_tour_id, MAX(created_at) AS latest_sale_at
				FROM commande WHERE canal_vente = 'terrain' AND field_tour_id IS NOT NULL
				GROUP BY field_tour_id
			) sales ON sales.field_tour_id = t.id";

		$total = (int) $connection->fetchOne("SELECT COUNT(DISTINCT t.id) $joins WHERE $where", $params);
		$pages = max(1, (int) ceil($total / $pageSize));
		$page = min($page, $pages);
		$offset = ($page - 1) * $pageSize;

		$summarySql = "SELECT COUNT(DISTINCT t.id) AS total,
			COUNT(DISTINCT CASE WHEN t.completed = 1 THEN t.id END) AS completed,
			COUNT(DISTINCT CASE WHEN t.completed = 0 THEN t.id END) AS cancelled,
			COUNT(DISTINCT CASE WHEN h.visited = 1 AND (h.visit_reason IS NULL OR h.visit_reason <> 'absent') THEN h.id END) AS visited_clients,
            COUNT(DISTINCT CASE WHEN h.visited = 1 AND h.visit_reason IS NOT NULL AND h.visit_reason <> 'absent' THEN h.id END) AS without_sale,
            COUNT(DISTINCT CASE WHEN h.visited = 1 AND h.visit_reason = 'absent' THEN h.id END) AS absent_clients
			$joins WHERE t.status = 'closed'";
		$summaryParams = [];
		if ($commercialId !== null) {
			$summarySql .= ' AND t.commercial_id = :commercial_id';
			$summaryParams['commercial_id'] = $commercialId;
		}
		$summary = $connection->fetchAssociative($summarySql, $summaryParams) ?: ['total' => 0, 'completed' => 0, 'cancelled' => 0, 'visited_clients' => 0];

		$tours = $connection->fetchAllAssociative("SELECT t.id, t.completed, t.started_at, t.closed_at,
			z.id AS zone_id, z.nom AS zone_name, c.nom AS commercial_name,
			COUNT(DISTINCT h.id) AS client_count,
			COUNT(DISTINCT CASE WHEN h.visited = 1 AND (h.visit_reason IS NULL OR h.visit_reason <> 'absent') THEN h.id END) AS visited_count,
            COUNT(DISTINCT CASE WHEN h.visited = 1 THEN h.id END) AS handled_count,
			MAX(h.visited_at) AS latest_visit_at, sales.latest_sale_at,
			COALESCE(t.closed_at, MAX(h.visited_at), sales.latest_sale_at) AS activity_at
			$joins WHERE $where
			GROUP BY t.id, t.completed, t.started_at, t.closed_at, z.id, z.nom, c.nom, sales.latest_sale_at
			ORDER BY COALESCE(t.closed_at, MAX(h.visited_at), sales.latest_sale_at, t.started_at) DESC, t.id DESC
			LIMIT $pageSize OFFSET $offset", $params);

		$clientHistory = [];
		$tourIds = array_column($tours, 'id');
		if ($tourIds !== []) {
			$placeholders = implode(', ', array_fill(0, count($tourIds), '?'));
			$clientRows = $connection->fetchAllAssociative(
				"SELECT tournee_id, client_id, client_name, company_name, client_code, city, visited, visited_at, visit_reason, visit_comment
				FROM tournee_client_history WHERE tournee_id IN ($placeholders)
				ORDER BY COALESCE(company_name, client_name), client_name",
				array_values($tourIds),
			);
			foreach ($clientRows as $clientRow) $clientHistory[$clientRow['tournee_id']][] = $clientRow;
		}

		foreach ($tours as &$tour) {
			$tour['clients'] = $clientHistory[$tour['id']] ?? [];
			$tour['date_estimated'] = $tour['closed_at'] === null && $tour['activity_at'] !== null;
		}
		unset($tour);

		return $this->render('tournee/history.html.twig', [
			'tours' => $tours,
			'summary' => array_map('intval', $summary),
			'total' => $total,
			'page' => $page,
			'pages' => $pages,
			'q' => $search,
			'status' => $status,
            'reasons' => TourVisitWithoutSale::REASONS,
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
		TourneeLifecycle $lifecycle,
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
			try { $lifecycle->create($tournee); }
			catch (\DomainException $error) { return $this->creationFailureResponse($request, $error->getMessage(), 409, $zoneRepository, $commercialRepository, $tourneeRepository); }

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
		$availableZones = $zoneRepository->count(['statut' => null]);
		$availableCommercials = $commercialRepository->count(['isCommercial' => true]);
		$reason = null;

		if ($availableCommercials === 0) {
			$reason = 'Aucun commercial n’est disponible. Ajoutez un commercial avant de créer une tournée.';
		} elseif ($availableZones === 0) {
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
	public function livrer(Request $request, Tournee $tournee, EntityManagerInterface $entityManager, CommercialVisitCompletion $visits): Response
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

		try { $visits->finish($client, $tournee); }
		catch (\DomainException $error) {
			$this->addFlash('error', $error->getMessage());
			return $this->redirectToRoute('tournee_show', ['id' => $tournee->getId()]);
		}

		$this->addFlash('success', 'Livraison enregistrée avec succès.');
		return $this->redirectToRoute('tournee_index');
	}

    #[Route('/{id}/revendeurs', name: 'tournee_clients', methods: ['GET'], requirements: ['id' => '\\d+'])]
    public function clients(Tournee $tournee, CommercialDeliverySummary $summaries): Response
    {
        $this->denyAccessUnlessCanManageTournee($tournee);
        $actor = $this->getUser();
        if (!$actor instanceof User) throw $this->createAccessDeniedException();
        $clients = array_values(array_filter($tournee->getClients()->toArray(), static fn (User $client) => $client->getType() === 'Revendeur'));
        usort($clients, static fn (User $a, User $b) => ($a->isDelivered() <=> $b->isDelivered())
            ?: strnatcasecmp($a->getNomSociete() ?? $a->getNomResponsable() ?? '', $b->getNomSociete() ?? $b->getNomResponsable() ?? ''));
        return $this->render('tournee/clients.html.twig', [
            'tournee' => $tournee, 'clients' => $clients,
            'summaries' => $summaries->forClients(array_map(static fn (User $client) => $client->getId(), $clients), $actor, $tournee),
            'is_admin' => $this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN'),
        ], new Response('', 200, ['Cache-Control' => 'private, no-store']));
    }

	#[Route('/tournee/{id}', name: 'tournee_show', methods: ['GET'])]
	public function show(Tournee $tournee, DistanceCalculator $distanceCalculator, CommercialDeliverySummary $summaries, EntityManagerInterface $manager): Response
	{
		$this->denyAccessUnlessCanManageTournee($tournee);

		$userLatitude = $this->getUser()->getLatitude();
		$userLongitude = $this->getUser()->getLongitude();
		$canCalculateDistance = $userLatitude !== null && $userLongitude !== null;

			$clients = array_values(array_filter($tournee->getClients()->toArray(), static fn ($client) => $client->getType() === 'Revendeur'));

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

        $visitCounts = $manager->getConnection()->fetchAssociative(
            'SELECT COUNT(*) AS handled, SUM(CASE WHEN visit_reason IS NULL THEN 1 ELSE 0 END) AS served FROM tournee_client_history WHERE tournee_id = ? AND visited = 1',
            [$tournee->getId()],
        );
		return $this->render('tournee/show.html.twig', [
			'tournee' => $tournee,
			'clients' => $clients,
            'visit_counts' => $visitCounts,
            'visit_reasons' => TourVisitWithoutSale::REASONS,
			'hasCurrentPosition' => $canCalculateDistance,
            'client_summaries' => $this->isGranted('ROLE_COMMERCIAL') && $this->getUser() instanceof User
                ? $summaries->forClients(array_map(static fn (User $client) => $client->getId(), $clients), $this->getUser()) : [],
		]);
	}

	#[Route('/tournee/{id}/delete', name: 'tournee_delete', methods: ['POST'])]
	public function delete(Tournee $tournee, Request $request, EntityManagerInterface $entityManager, ManagedMailer $mailer, TourneeLifecycle $lifecycle): Response
	{
		$this->denyAccessUnlessCanManageTournee($tournee);

		$submittedToken = $request->request->get('_token');

		// Vérifie la validité du jeton CSRF
		if ($this->isCsrfTokenValid('delete' . $tournee->getId(), $submittedToken)) {
			if ($tournee->getStatus() === 'closed') {
				$this->addFlash('info', 'Cette tournée est déjà clôturée.');
				return $this->redirectToRoute('tournee_index');
			}

			try {
				$result = $lifecycle->close($tournee);
			} catch (\DomainException $error) {
				$this->addFlash('danger', $error->getMessage());
				return $this->redirectToRoute('tournee_index', [], 303);
			}
			if ($result['closed'] > 0) {
				// Envoi de l'email
				$email = (new Email())
					->from('service@sym-boost.com') // Adresse de l'expéditeur
					->to('promobile59810@gmail.com') // Adresse du destinataire
					->subject('Tournée efféctuée et clutorée')
					->html(
						'<p>Bonjour,</p>' .
							'<p>La tournée de la <strong>Zone ' . htmlspecialchars($tournee->getZone()->getNom(), ENT_QUOTES) . '</strong> a été effectuée et clôturée avec succès.</p>' .
							'<p><strong>Zone :</strong> ' . htmlspecialchars($tournee->getZone()->getNom(), ENT_QUOTES) . '</p>' .
							'<p><strong>Commercial :</strong> ' . htmlspecialchars($tournee->getCommercial()->getNom(), ENT_QUOTES) . '</p>' .
							'<p>Cordialement,</p>' .
							'<p>L\'équipe de gestion</p>'
					);


				try {
					$mailer->send('tour.closed', $email, ['zone' => $tournee->getZone()->getNom(), 'commercial' => $tournee->getCommercial()->getNom()]);
					$this->addFlash('success', 'La tournée a été cloturée avec succès. Un email de notification a été envoyé.');
				} catch (\Exception $e) {
					$this->addFlash('warning', 'La tournée a été clôturée, mais l’email de notification n’a pas pu être envoyé.');
				}
			} else {
				$this->addFlash('info', 'Cette tournée est déjà clôturée.');
			}
		} else {
			$this->addFlash('error', 'Jeton de sécurité invalide. La suppression a échoué.');
		}


		return $this->redirectToRoute('tournee_index', [], 303);
	}

	private function denyAccessUnlessCanManageTournee(Tournee $tournee): void
	{
		if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN')) {
			return;
		}

		$user = $this->getUser();
		if ($user instanceof \App\Entity\User && !$user->hasCommercialModule('tournees')) {
			throw $this->createAccessDeniedException('Le module tournées ne vous est pas attribué.');
		}
		if (!$user || $tournee->getCommercial()?->getEmail() !== $user->getUserIdentifier()) {
			throw $this->createAccessDeniedException('Vous ne pouvez pas accéder à cette tournée.');
		}
	}
}
