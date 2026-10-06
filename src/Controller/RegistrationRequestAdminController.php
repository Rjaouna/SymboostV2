<?php

namespace App\Controller;

use App\Entity\RegistrationRequest;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class RegistrationRequestAdminController extends AbstractController
{
    #[Route('/app/inscriptions/{id}/annuler', name: 'app_registration_request_cancel', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function cancel(
        Request $request,
        RegistrationRequest $registrationRequest,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid(
            'cancel-registration-request-'.$registrationRequest->getId(),
            $request->getPayload()->getString('_token'),
        )) {
            throw $this->createAccessDeniedException('Le jeton de sécurité a expiré.');
        }

        if (in_array($registrationRequest->getStatus(), [
            RegistrationRequest::STATUS_COMPLETED,
            RegistrationRequest::STATUS_SUPERSEDED,
        ], true)) {
            $this->addFlash('info', 'Cette demande est déjà clôturée.');

            return $this->redirectToRoute('app_syma_business');
        }

        $registrationRequest->supersede();
        $entityManager->flush();

        $this->addFlash('success', sprintf(
            'La demande pour %s a été annulée. Cette adresse peut maintenant recommencer l’inscription.',
            $registrationRequest->getEmail(),
        ));

        return $this->redirectToRoute('app_syma_business');
    }
}
