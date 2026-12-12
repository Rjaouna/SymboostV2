<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class DesignSystemController extends AbstractController
{
    #[Route('/_ui/design-system', name: 'app_ui_design_system', methods: ['GET'], env: ['dev', 'test'])]
    public function index(): Response
    {
        return $this->render('design_system/index.html.twig', ['hide_network_news' => true]);
    }
}
