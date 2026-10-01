<?php

namespace App\Controller\InterfacesUsers;

use App\Repository\CommandeRepository;
use App\Entity\User;
use App\Repository\LignesCommandeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted('ROLE_USER')]
class UserLignesCommande extends AbstractController
{
	#[Route('/commandes/{numeroCommande}/lignes', name: 'lignes_commande_show')]
	public function showLignesCommande(string $numeroCommande, LignesCommandeRepository $lignesCommandeRepo, CommandeRepository $commandeRepo): Response
	{
		// Récupérer la commande par numéro
		$commande = $commandeRepo->findOneBy(['numero' => $numeroCommande]); // Remplacez 'numeroCommande' par le champ approprié dans votre entité Commande

		// Vérifier si la commande existe
		if (!$commande) {
			$this->addFlash('error', 'Commande non trouvée.');
			return $this->redirectToRoute('app_syma_business'); // Remplacez par une route existante
		}

		$currentUser = $this->getUser();
		if (
			!$currentUser instanceof User
			|| (!$this->isGranted('ROLE_ADMIN') && $commande->getUser()?->getId() !== $currentUser->getId())
		) {
			throw $this->createAccessDeniedException('Vous ne pouvez pas consulter les lignes de cette commande.');
		}

		// Récupérer les lignes de commande associées à cette commande
		$lignesCommande = $lignesCommandeRepo->findBy(['commande' => $commande]);

		// Renvoyer le rendu de la vue avec les lignes de commande
		return $this->render('interfaces_users/lignes_commande/show.html.twig', [
			'lignesCommande' => $lignesCommande,
			'numeroCommande' => $numeroCommande,
			'commande' => $commande,
		]);
	}
}
