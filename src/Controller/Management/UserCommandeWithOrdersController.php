<?php
// src/Controller/UserCommandController.php

namespace App\Controller\Management;

use App\Repository\CommandeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted('ROLE_ADMIN')]
class UserCommandeWithOrdersController extends AbstractController
{
	#[Route('/management/admin/users-with-orders', name: 'users_with_orders')]
	public function index(
		CommandeRepository $commandeRepository
	): Response {
		return $this->render('interfaces_admin/user_commande_with_orders/index.html.twig', [
			'usersWithOrders' => $commandeRepository->findOpenDeliveryGroups(),
		]);
	}
}
