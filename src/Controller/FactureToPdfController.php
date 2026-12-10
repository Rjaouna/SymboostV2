<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\FactureRepository;
use App\Repository\SymaBusinessConfigRepository;
use App\Service\InvoiceNumberingService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class FactureToPdfController extends AbstractController
{
    #[Route('/invoice/pdf/{id}/processor', name: 'app_invoice_pdf_processor')]
    public function downloadFacturePdf(
        int $id,
        FactureRepository $factureRepository,
        SymaBusinessConfigRepository $symaBusinessConfigRepository,
        InvoiceNumberingService $invoiceNumbering,
        \App\Service\FieldSaleInvoicing $fieldInvoicing,
    ): Response {
        $facture = $factureRepository->find($id);
        if (!$facture) {
            throw $this->createNotFoundException('Facture introuvable.');
        }

        $currentUser = $this->getUser();
        if (
            !$currentUser instanceof User
            || (!$this->isGranted('ROLE_ADMIN') && $facture->getClient()?->getId() !== $currentUser->getId()
                && !($this->isGranted('ROLE_COMMERCIAL') && $fieldInvoicing->canRead($facture, $currentUser)))
        ) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas consulter cette facture.');
        }

        $agent = $symaBusinessConfigRepository->findOneBy([]);
        $html = $this->renderView('interfaces_users/factures/etats/factures_etat.html.twig', [
            'facture' => $facture,
            'issuer' => [
                'company' => $this->configuredValue($agent?->getRaisonSociale(), 'PRO-MOBILE'),
                'address' => $this->configuredValue($agent?->getAdresse(), '30 PLACE DE LA NOUVELLE AVENTURE, 59000 LILLE'),
                'phone' => $this->configuredValue($agent?->getNumeroDeTelephone(), '03 20 86 16 64'),
                'siren' => $this->configuredValue($agent?->getNumeroDeRegistre(), '531565596'),
                'siret' => $this->configuredValue($agent?->getNumeroSiret(), '53156559600016'),
                'vat' => $this->configuredValue($agent?->getNumeroDeTvaIntracommunautaire(), 'FR19531565596'),
            ],
        ]);

        $pdfOptions = new Options();
        $pdfOptions->set('defaultFont', 'Arial');
        $pdfOptions->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($pdfOptions);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $response = new Response(
            $dompdf->output(),
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/pdf',
            ],
        );
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $invoiceNumbering->buildDownloadFilename($facture)),
        );

        return $response;
    }

    private function configuredValue(?string $value, string $fallback): string
    {
        $value = trim((string) $value);

        return '' === $value || '0000000000' === preg_replace('/\D+/', '', $value) ? $fallback : $value;
    }
}
