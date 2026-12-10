<?php

namespace App\Controller;

use App\Service\CommercialWorkspace;
use App\Service\CommercialDeliverySummary;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_COMMERCIAL')]
final class CommercialWorkspaceController extends AbstractController
{
    #[Route('/commercial/clients', name: 'commercial_clients', methods: ['GET'])]
    public function clients(Request $request, CommercialWorkspace $workspace, CommercialDeliverySummary $summaries): Response
    {
        $data = $workspace->clients(
            $this->getUser(), $request->query->getString('q'), $request->query->getInt('page', 1), $request->query->getString('mode') === 'standalone'
        );
        $data['delivery_summaries'] = $summaries->forClients(array_column($data['clients'], 'id'), $this->getUser());
        return $this->render('interfaces_commercial/clients.html.twig', $data);
    }
}
