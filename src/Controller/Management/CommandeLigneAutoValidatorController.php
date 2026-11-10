<?php

namespace App\Controller\Management;

use App\Repository\CommandeRepository;
use App\Service\OrderPreparationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class CommandeLigneAutoValidatorController extends AbstractController
{
    #[Route('/management/commande/{numeroCommande}/ajouter-lignes', name: 'Commande_Ligne_Auto_Validato', methods: ['POST'])]
    public function ajouterLignesCommande(string $numeroCommande, Request $request, CommandeRepository $commandeRepo, OrderPreparationService $preparation): Response
    {
        if (!$this->isCsrfTokenValid('prepare_all_'.$numeroCommande, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('La confirmation a expiré.');
        }
        $order = $commandeRepo->findOneBy(['numero' => $numeroCommande]);
        if (!$order) { $this->addFlash('error', 'Commande introuvable.'); }
        else {
            try { $preparation->complete($order, $this->getUser()?->getNomResponsable()); $this->addFlash('success', 'Toutes les lignes de la commande ont été préparées.'); }
            catch (\DomainException $error) { $this->addFlash('error', $error->getMessage()); }
        }
        return $this->redirectToRoute('users_with_orders');
    }
}
