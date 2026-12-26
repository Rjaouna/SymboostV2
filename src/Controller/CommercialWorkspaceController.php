<?php

namespace App\Controller;

use App\Service\CommercialWorkspace;
use App\Service\CommercialDeliverySummary;
use App\Service\CommercialHomeProgress;
use App\Service\CommercialAccess;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_COMMERCIAL')]
final class CommercialWorkspaceController extends AbstractController
{
    #[Route('/commercial/home-progress', name: 'commercial_home_progress', methods: ['GET'])]
    public function homeProgress(CommercialHomeProgress $progress, CommercialAccess $access): Response
    {
        $access->require('tournees');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $data = $progress->forUser($user);
        $response = $this->json([
            'html' => $this->renderView('interfaces_commercial/accueil/_progress.html.twig', [
                'progress' => $data,
            ]),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    #[Route('/commercial/clients', name: 'commercial_clients', methods: ['GET'])]
    public function clients(Request $request, CommercialWorkspace $workspace, CommercialDeliverySummary $summaries, CommercialAccess $access): Response
    {
        $access->require($request->query->getString('mode') === 'standalone' ? 'hors_tournee' : 'tournees');
        $data = $workspace->clients(
            $this->getUser(), $request->query->getString('q'), $request->query->getInt('page', 1), $request->query->getString('mode') === 'standalone'
        );
        $data['delivery_summaries'] = $summaries->forClients(array_column($data['clients'], 'id'), $this->getUser());
        return $this->render('interfaces_commercial/clients.html.twig', $data);
    }
}
