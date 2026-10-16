<?php
// src/Controller/GeocodingController.php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\GeocodingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/geocoding')]
#[IsGranted('ROLE_ADMIN')]
class GeocodingController extends AbstractController
{
    #[Route('/update-coordinates', name: 'geocoding_update_coordinates', methods: ['GET', 'POST'])]
    public function updateCoordinates(
        Request $request,
        UserRepository $userRepository,
        GeocodingService $geocodingService,
        EntityManagerInterface $entityManager
    ): Response {
        if ($request->isMethod('GET')) {
            return $this->render('maintenance/confirm.html.twig', [
                'title' => 'Actualiser la carte des clients',
                'description' => 'Rechercher les coordonnées des clients dont la position manque. Le traitement peut prendre quelques instants.',
                'action_route' => 'geocoding_update_coordinates',
                'token_id' => 'update_coordinates',
                'confirm_label' => 'Actualiser les coordonnées',
            ]);
        }
        if (!$this->isCsrfTokenValid('update_coordinates', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('La confirmation a expiré.');
        }
        $clients = $userRepository->findClientsMissingCoordinates();

        if ($clients === []) {
            $this->addFlash('info', 'Tous les clients avec une adresse sont déjà géolocalisés.');

            return $this->redirectToRoute('app_syma_business');
        }

        $updated = 0;

        foreach ($clients as $client) {
            if ($geocodingService->updateCoordinates($client)) {
                ++$updated;
            }
        }

        $entityManager->flush();

        if ($updated > 0) {
            $this->addFlash('success', sprintf(
                '%d client%s ajouté%s à la carte.',
                $updated,
                $updated > 1 ? 's' : '',
                $updated > 1 ? 's' : ''
            ));
        }

        $failed = count($clients) - $updated;
        if ($failed > 0) {
            $this->addFlash('warning', sprintf(
                '%d adresse%s n\'ont pas pu être géolocalisée%s.',
                $failed,
                $failed > 1 ? 's' : '',
                $failed > 1 ? 's' : ''
            ));
        }

        return $this->redirectToRoute('app_syma_business');
    }
}
