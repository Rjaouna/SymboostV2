<?php

namespace App\Controller;

use App\Entity\{Tournee, User};
use App\Service\TourneeLifecycle;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/tournee/gestion')]
final class TourManagementController extends AbstractController
{
    #[Route('/generer', name: 'tournee_generate', methods: ['GET', 'POST'])]
    public function generate(Request $request, TourneeLifecycle $lifecycle): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('tournee_generate', $request->request->getString('_token'))) throw $this->createAccessDeniedException('La confirmation a expiré.');
            try {
                $count = $lifecycle->generate($request->request->all('assignments'), $request->request->all('counts'), $request->request->getString('_scope'));
                $this->addFlash('success', sprintf('%d tournée(s) générée(s). Les revendeurs ont été affectés à leur tournée.', $count));
                return $this->redirectToRoute('tournee_index', [], 303);
            } catch (\DomainException $error) { $this->addFlash('danger', $error->getMessage()); return $this->redirectToRoute('tournee_generate', [], 303); }
        }
        return $this->render('tournee/generate.html.twig', $lifecycle->plan());
    }

    #[Route('/cloturer', name: 'tournee_close_all', methods: ['POST'])]
    #[Route('/annuler', name: 'tournee_cancel_all', methods: ['POST'])]
    public function closeAll(Request $request, TourneeLifecycle $lifecycle): Response
    {
        $cancel = $request->attributes->get('_route') === 'tournee_cancel_all';
        if (!$this->isCsrfTokenValid($cancel ? 'tournee_cancel_all' : 'tournee_close_all', $request->request->getString('_token'))) throw $this->createAccessDeniedException('La confirmation a expiré.');
        try {
            $actor = $this->getUser();
            if (!$actor instanceof User) throw $this->createAccessDeniedException('Session administrateur invalide.');
            $result = $lifecycle->close(cancel: $cancel, expectedScope: $request->request->getString('_scope'), actor: $actor);
            $total = $result['closed'] + $result['cancelled'];
            $message = sprintf('%d tournée(s) clôturée(s), %d annulée(s). %d visite(s) restante(s) libérée(s).', $result['closed'], $result['cancelled'], $result['released']);
            if ($cancel && $result['salesCancelled'] > 0) $message .= sprintf(' %d vente(s) terrain annulée(s) et remise(s) en stock.', $result['salesCancelled']);
            $this->addFlash($total ? 'success' : 'info', $total ? $message : 'Aucune tournée à traiter.');
        } catch (\DomainException $error) { $this->addFlash('danger', $error->getMessage()); }
        return $this->redirectToRoute('tournee_index', [], 303);
    }

    #[Route('/{id}/annuler', name: 'tournee_cancel', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function cancel(Tournee $tour, Request $request, TourneeLifecycle $lifecycle): Response
    {
        if (!$this->isCsrfTokenValid('tournee_cancel_'.$tour->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('La confirmation a expiré.');
        }
        $actor = $this->getUser();
        if (!$actor instanceof User) throw $this->createAccessDeniedException('Session administrateur invalide.');
        if ($tour->getStatus() === 'closed') {
            $this->addFlash('info', 'Cette tournée est déjà clôturée.');
            return $this->redirectToRoute('tournee_index', [], 303);
        }
        try {
            $result = $lifecycle->close(single: $tour, cancel: true, actor: $actor);
            $this->addFlash('success', sprintf(
                'Tournée #%d clôturée. %d visite(s) libérée(s), %d vente(s) terrain annulée(s).',
                $tour->getId(), $result['released'], $result['salesCancelled']
            ));
        } catch (\DomainException $error) {
            $this->addFlash('danger', $error->getMessage());
        }
        return $this->redirectToRoute('tournee_index', [], 303);
    }
}
