<?php

namespace App\Controller;

use App\Entity\{Commande, User};
use App\Repository\ChapeletRepository;
use App\Service\{ChapeletCodeFormatValidator, CommercialAccess, CommercialOrderPicking};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_COMMERCIAL')]
final class CommercialOrderPickingController extends AbstractController
{
    #[Route('/commercial/pointage-count', name: 'commercial_order_picking_count', methods: ['GET'])]
    public function count(CommercialAccess $access, CommercialOrderPicking $picking): Response
    {
        $access->require('pointage');
        $seller = $this->getUser();
        if (!$seller instanceof User) throw $this->createAccessDeniedException();
        $response = $this->json(['count' => $picking->count($seller)]);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    #[Route('/commercial/pointage', name: 'commercial_order_picking', methods: ['GET'])]
    public function index(CommercialAccess $access, CommercialOrderPicking $picking): Response
    {
        $access->require('pointage');
        return $this->render('interfaces_commercial/pointage/index.html.twig', ['orders' => $picking->orders($this->getUser())]);
    }

    #[Route('/commercial/pointage/{id}', name: 'commercial_order_scan', requirements: ['id' => '\\d+'], methods: ['GET', 'POST'])]
    public function scan(Commande $order, Request $request, CommercialOrderPicking $picking,
        ChapeletRepository $bundles, ChapeletCodeFormatValidator $codes): Response
    {
        $seller = $this->getUser();
        if (!$seller instanceof User) throw $this->createAccessDeniedException();
        $picking->assertAccess($order, $seller);
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('commercial_pick_'.$order->getId(), $request->request->getString('_token'))) {
                return $this->json(['error' => 'Le formulaire a expiré. Rouvrez la commande.'], 403);
            }
            $code = $codes->normalize($request->request->getString('code'));
            $bundle = $bundles->findOneBy(['codeChapelet' => $code]);
            if (!$bundle || !$bundle->getTypeCartes()) return $this->json(['error' => 'Chapelet introuvable.'], 404);
            try {
                $picking->scan($order, $seller, $bundle);
                return $this->json(['complete' => in_array($order->getStatus(), ['validee', 'livree'], true), 'lines' => array_map(
                    static fn (array $line): array => ['name' => $line['type']->getNom(), 'validated' => $line['validated'], 'quantity' => $line['quantity']],
                    $order->getPreparationLines()
                )]);
            } catch (\DomainException $error) {
                return $this->json(['error' => $error->getMessage()], 409);
            }
        }
        return $this->render('interfaces_commercial/pointage/scan.html.twig', ['order' => $order]);
    }
}
