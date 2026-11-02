<?php

namespace App\Controller\Management;

use App\Repository\CommandeRepository;
use App\Service\OrderPreparationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class CommandeLigneAutoValidatorController extends AbstractController
{
    #[Route('/management/commande/{numeroCommande}/ajouter-lignes', name: 'Commande_Ligne_Auto_Validato', methods: ['GET'])]
    public function ajouterLignesCommande(string $numeroCommande, CommandeRepository $commandeRepo, OrderPreparationService $preparation): Response
    {
        $order = $commandeRepo->findOneBy(['numero' => $numeroCommande]);
        if (!$order) { $this->addFlash('error', 'Commande introuvable.'); }
        else {
            try { $preparation->complete($order, $this->getUser()?->getNomResponsable()); $this->addFlash('success', 'Toutes les lignes de la commande ont été préparées.'); }
            catch (\DomainException $error) { $this->addFlash('error', $error->getMessage()); }
        }
        return $this->redirectToRoute('users_with_orders');
    }
}
