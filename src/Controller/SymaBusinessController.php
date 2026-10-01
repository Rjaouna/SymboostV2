<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\ProfileCompletionService;
use App\Service\ResellerDashboardMetrics;
use App\Repository\BannerRepository;
use App\Repository\FactureRepository;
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
        ResellerDashboardMetrics $dashboardMetrics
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
        // Récupérer tous les clients avec coordonnées
        $clientsWithCoordinates = $clientRepository->findAllWithCoordinates();
        

        // Récupérer toutes les factures pour l'utilisateur connecté
        $factures = $factureRepository->findBy(['client' => $user, 'seen' => null]);
        $missingProperties = $this->profileCompletionService->checkProfileCompleteness($user);

        if (!empty($missingProperties) && !$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_SUPER_ADMIN')) {
            $this->addFlash('warning', 'Veuillez compléter votre profil. <a href="' . $this->generateUrl('app_profile_edit') . '">Cliquez ici pour compléter votre profil</a>.');
        }


        return $this->render('syma_business/index.html.twig', [
            'controller_name' => 'SymaBusinessController',
            'user' => $user,
            'missingProperties' => $missingProperties,
            'factures' => $factures,
            'clients' => $clientsWithCoordinates,
            'reseller_dashboard' => $dashboardMetrics->forUser($user),


        ]);
    }
}
