<?php

namespace App\Controller;

use App\Entity\FieldSaleInvoice;
use App\Repository\UserRepository;
use App\Service\{CommercialWorkspace, FieldSaleInvoicing};
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_COMMERCIAL')]
final class FieldSaleInvoiceController extends AbstractController
{
    #[Route('/advinced/api/commandes/{clientId}/facturation', name: 'commercial_invoice_preview', methods: ['GET'])]
    public function preview(int $clientId, Request $request, UserRepository $users, FieldSaleInvoicing $invoicing): JsonResponse
    {
        $client = $users->find($clientId);
        if (!$client) throw $this->createNotFoundException();
        try {
            return $this->privateJson(['quote' => $invoicing->quote($client, $this->getUser(), $request->query->all('orders'))]);
        } catch (\DomainException $error) { return $this->privateJson(['error' => $error->getMessage()], 409); }
    }

    #[Route('/advinced/api/commandes/{clientId}/facturation/{operationId}', name: 'commercial_invoice_status', methods: ['GET'])]
    public function status(int $clientId, string $operationId, UserRepository $users, FieldSaleInvoicing $invoicing, CommercialWorkspace $workspace): JsonResponse
    {
        $client = $users->find($clientId);
        if (!$client) throw $this->createNotFoundException();
        try {
            $receipt = $invoicing->receipt($operationId, $client, $this->getUser());
            if ($receipt) return $this->privateJson($this->result($receipt));
            $workspace->assertClientAccess($client);
            // Absence is not a failed write: it may still be running in another request.
            return $this->privateJson(['completed' => false]);
        } catch (\DomainException $error) { return $this->privateJson(['error' => $error->getMessage()], 422); }
    }

    #[Route('/advinced/api/commandes/{clientId}/valider-livraison', name: 'advinced_api_commandes_valider_livraison', methods: ['POST'])]
    public function issue(int $clientId, Request $request, UserRepository $users, FieldSaleInvoicing $invoicing, LoggerInterface $logger): JsonResponse
    {
        if (!$this->isCsrfTokenValid('commercial_delivery_'.$clientId, $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->privateJson(['error' => 'Le formulaire a expiré. Rouvrez la livraison.'], 403);
        }
        $client = $users->find($clientId);
        if (!$client) throw $this->createNotFoundException();
        try {
            $data = json_decode($request->getContent(), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new \JsonException();
            return $this->privateJson($this->result($invoicing->issue($client, $this->getUser(), $data)));
        } catch (\JsonException $error) {
            return $this->privateJson(['error' => 'La demande de facturation est invalide.'], 422);
        } catch (\DomainException|\InvalidArgumentException $error) {
            return $this->privateJson(['error' => $error->getMessage()], 409);
        } catch (\Symfony\Component\Security\Core\Exception\AccessDeniedException $error) {
            throw $error;
        } catch (\Throwable $error) {
            $logger->error('Field sale invoice could not be confirmed.', ['client' => $clientId, 'exception' => $error]);
            return $this->privateJson(['error' => 'La facturation n’a pas pu être confirmée. Vérifiez le résultat avant de réessayer.'], 503);
        }
    }

    private function result(FieldSaleInvoice $receipt): array
    {
        $invoice = $receipt->getInvoice();
        return ['completed' => true, 'operationId' => $receipt->getId(), 'invoiceId' => $invoice->getId(),
            'visitCompleted' => $receipt->isVisitCompleted(), 'tourId' => $receipt->getTourId(),
            'number' => $invoice->getNumeroFacture(), 'paymentMethod' => $invoice->getModePaiement(),
            'paymentStatus' => $invoice->getStatutPaiement(), 'totalCents' => (int) round($invoice->getMontantTTC() * 100),
            'invoiceUrl' => $this->generateUrl('commercial_field_invoice', ['id' => $invoice->getId()]),
            'pdfUrl' => $this->generateUrl('app_invoice_pdf_processor', ['id' => $invoice->getId()])];
    }

    private function privateJson(array $data, int $status = 200): JsonResponse
    {
        return $this->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }
}
