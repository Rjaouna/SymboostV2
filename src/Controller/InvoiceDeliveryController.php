<?php

namespace App\Controller;

use App\Entity\Facture;
use App\Service\InvoiceFulfilment;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class InvoiceDeliveryController extends AbstractController
{
    #[Route('/facture/{id}/livraison', name: 'admin_invoice_delivery', methods: ['GET', 'POST'])]
    public function delivery(Facture $invoice, Request $request, InvoiceFulfilment $fulfilment): Response
    {
        if ($invoice->getType() !== 'FAC') throw $this->createNotFoundException();
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('invoice_delivery_'.$invoice->getId(), $request->request->getString('_token'))) throw $this->createAccessDeniedException('Le formulaire a expiré.');
            try {
                if (!$request->request->getBoolean('confirmed')) throw new \DomainException('Confirmez la remise effective des cartes au client.');
                $fulfilment->confirm($invoice, $request->request->all('delivered'), $this->getUser());
                $this->addFlash('success', 'Le suivi de livraison a été enregistré.');
                return $this->redirectToRoute('app_facture_list', [], Response::HTTP_SEE_OTHER);
            } catch (\DomainException $exception) { $error = $exception->getMessage(); }
        }
        $response = $this->render('interfaces_admin/factures/delivery.html.twig', ['facture' => $invoice, 'links' => $fulfilment->links($invoice), 'delivery_error' => $error]);
        $response->setStatusCode($error ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        return $response;
    }
}
