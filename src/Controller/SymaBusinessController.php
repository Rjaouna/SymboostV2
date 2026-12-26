<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\ProfileCompletionService;
use App\Service\ResellerDashboardMetrics;
use App\Service\TourneeOverview;
use App\Service\CommercialHomeProgress;
use App\Service\CommercialOrderPicking;
use App\Repository\CommercialRepository;
use App\Repository\BannerRepository;
use App\Repository\CarteSimRepository;
use App\Repository\CommandeRepository;
use App\Repository\FactureRepository;
use App\Repository\RegistrationRequestRepository;
use App\Repository\TourneeRepository;
use App\Repository\UserRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\Configuration\BusinessConfigChecker;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

class SymaBusinessController extends AbstractController
{
    private $businessConfigChecker;
    private ProfileCompletionService $profileCompletionService;

    public function __construct(BusinessConfigChecker $businessConfigChecker, ProfileCompletionService $profileCompletionService)
    {
        $this->businessConfigChecker = $businessConfigChecker;
        $this->profileCompletionService = $profileCompletionService;
    }
    
    #[IsGranted('ROLE_USER')]
    #[Route('', name: 'app_syma_business')]
    public function index(
        BannerRepository $bannerRepository,
        FactureRepository $factureRepository,
        UserRepository $clientRepository,
        RegistrationRequestRepository $registrationRequestRepository,
        CommercialRepository $commercialRepository,
        TourneeRepository $tourneeRepository,
        CommandeRepository $commandeRepository,
        CarteSimRepository $carteSimRepository,
        ResellerDashboardMetrics $dashboardMetrics,
        TourneeOverview $tourneeOverview,
        CommercialHomeProgress $commercialHomeProgress,
        CommercialOrderPicking $commercialOrderPicking,
    ): Response
    {
        if (!$this->businessConfigChecker->isConfigComplete() && $this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('app_syma_business_config_new'); // Redirige vers la configuration
        }
        // Récupérer l'utilisateur connecté
        $user = $this->getUser();

        // Vérifier si l'utilisateur est bien connecté
        if (!$user instanceof User) {
            // Rediriger vers une page de connexion si l'utilisateur n'est pas connecté
            return $this->redirectToRoute('app_login');
        }

        // The commercial landing page is intentionally task-focused and needs no reseller dashboard data.
        if ($this->isGranted('ROLE_COMMERCIAL') && !$this->isGranted('ROLE_ADMIN')) {
            $commercial = $commercialRepository->findOneBy(['email' => $user->getUserIdentifier()]);
            $progress = $commercialHomeProgress->forUser($user);

            return $this->render('syma_business/index.html.twig', [
                'factures' => [],
                'commercial_tour_count' => $commercial ? $tourneeRepository->countOpenByCommercial($commercial->getId()) : 0,
                'commercial_picking_count' => $user->hasCommercialModule('pointage') ? $commercialOrderPicking->count($user) : 0,
                'commercial_home_progress' => $progress,
            ]);
        }

        // Récupérer tous les clients avec coordonnées
        $clientsWithCoordinates = $this->isGranted('ROLE_ADMIN') ? $clientRepository->findAllWithCoordinates() : [];
        

        // Récupérer toutes les factures pour l'utilisateur connecté
        $factures = $factureRepository->findBy(['client' => $user, 'seen' => null]);
        $missingProperties = $this->profileCompletionService->checkProfileCompleteness($user);

        if (!empty($missingProperties) && !$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_SUPER_ADMIN')) {
            $this->addFlash('warning', 'Les informations de votre société sont incomplètes. Contactez votre administrateur pour compléter votre compte.');
        }


        $dashboardSummary = [
            'orders' => 0,
            'pending_orders' => 0,
            'assigned_quotas' => 0,
            'quota_types' => 0,
            'available_stock' => 0,
            'stock_types' => 0,
            'today_sales' => 0,
            'pending_accounts' => 0,
            'incomplete_registrations' => 0,
            'alerts' => 0,
        ];
        $onlineClients = [];
        $onlineClientsCount = 0;
        $incompleteRegistrations = [];

        if ($this->isGranted('ROLE_ADMIN')) {
            $orderCounts = array_column($commandeRepository->countByStatus(), 'count', 'status');
            $quotaCounts = $clientRepository->countResellersByQuota();
            $stockCounts = $carteSimRepository->countByType();
            $activeSince = new \DateTimeImmutable('-10 minutes');
            $onlineClients = $clientRepository->findRecentlyActiveResellers($activeSince);
            $onlineClientsCount = $clientRepository->countRecentlyActiveResellers($activeSince);
            $incompleteRegistrations = $registrationRequestRepository->findOpenRegistrations();
            $pendingAccounts = $clientRepository->countPendingResellers();
            $incompleteRegistrationsCount = count($incompleteRegistrations);

            $dashboardSummary = [
                'orders' => array_sum(array_map('intval', $orderCounts)),
                'pending_orders' => (int) ($orderCounts['en_attente'] ?? 0),
                'assigned_quotas' => array_sum(array_map(static fn (array $row): int => (int) $row['count'], $quotaCounts)),
                'quota_types' => count(array_filter($quotaCounts, static fn (array $row): bool => $row['quota'] !== null)),
                'available_stock' => array_sum(array_map(static fn (array $row): int => (int) $row['count'], $stockCounts)),
                'stock_types' => count($stockCounts),
                'today_sales' => $commandeRepository->countCreatedSince(new \DateTimeImmutable('today')),
                'pending_accounts' => $pendingAccounts,
                'incomplete_registrations' => $incompleteRegistrationsCount,
                'alerts' => $pendingAccounts + $incompleteRegistrationsCount,
            ];
        }

        return $this->render('syma_business/index.html.twig', [
            'controller_name' => 'SymaBusinessController',
            'user' => $user,
            'missingProperties' => $missingProperties,
            'factures' => $factures,
            'clients' => $clientsWithCoordinates,
            'reseller_dashboard' => $dashboardMetrics->forUser($user),
            'dashboard_summary' => $dashboardSummary,
            'tour_metrics' => $this->isGranted('ROLE_ADMIN') ? $tourneeOverview->metrics() : null,
            'pending_tours' => $this->isGranted('ROLE_ADMIN') ? $tourneeOverview->awaitingClosure() : [],
            'online_clients' => $onlineClients,
            'online_clients_count' => $onlineClientsCount,
            'incomplete_registrations' => $incompleteRegistrations,


        ]);
    }
}
