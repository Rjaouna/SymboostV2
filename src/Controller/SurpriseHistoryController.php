<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\SurpriseWinRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class SurpriseHistoryController extends AbstractController
{
    #[Route('/mes-cadeaux', name: 'surprise_history', methods: ['GET'])]
    public function history(Request $request, SurpriseWinRepository $wins): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User || $user->getType() !== 'Revendeur') { throw $this->createAccessDeniedException('Cet espace est réservé aux revendeurs.'); }
        $page = max(1, $request->query->getInt('page', 1));
        return $this->render('surprise/history.html.twig', ['wins' => $wins->history(reseller: $user, offset: ($page - 1) * 50), 'total' => $wins->count(['reseller' => $user]), 'page' => $page, 'admin' => false]);
    }
}
