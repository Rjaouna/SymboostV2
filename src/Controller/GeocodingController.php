<?php
// src/Controller/GeocodingController.php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\GeocodingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/geocoding')]
#[IsGranted('ROLE_ADMIN')]
class GeocodingController extends AbstractController
{
    #[Route('/update-coordinates', name: 'geocoding_update_coordinates', methods: ['GET'])]
    public function updateCoordinates(
        UserRepository $userRepository,
        GeocodingService $geocodingService,
        EntityManagerInterface $entityManager
    ): Response {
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
