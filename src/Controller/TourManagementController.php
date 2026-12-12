<?php

namespace App\Controller;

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
            $result = $lifecycle->close(cancel: $cancel, expectedScope: $request->request->getString('_scope'));
            $total = $result['closed'] + $result['cancelled'];
            $this->addFlash($total ? 'success' : 'info', $total ? sprintf('%d tournée(s) clôturée(s), %d annulée(s). %d visite(s) restante(s) libérée(s).', $result['closed'], $result['cancelled'], $result['released']) : 'Aucune tournée à traiter.');
        } catch (\DomainException $error) { $this->addFlash('danger', $error->getMessage()); }
        return $this->redirectToRoute('tournee_index', [], 303);
    }
}
