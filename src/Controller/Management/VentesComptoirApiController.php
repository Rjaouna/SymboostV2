<?php

namespace App\Controller\Management;

use App\Entity\User;
use App\Entity\CarteSim;
use App\Entity\Commande;
use App\Entity\LignesCommande;
use App\Form\ClientSelectType;
use App\Repository\UserRepository;
use App\Repository\CarteSimRepository;
use App\Repository\ChapeletRepository;
use App\Repository\CommandeRepository;
use App\Service\ChapeletCodeFormatValidator;
use App\Service\ChapeletScanDetailsPresenter;
use App\Service\OrderNumberingService;
use App\Service\BundleReservation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class VentesComptoirApiController extends AbstractController
{
    #[Route('/management/select-client', name: 'select_client')]
    public function selectClient(Request $request, Security $security): Response
    {
        $form = $this->createForm(ClientSelectType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selectedClient = $form->get('client')->getData();
            $user = $security->getUser(); // Utilisation du service injecté dans la méthode

            // Redirection vers biper_commande_comptoir avec l'ID utilisateur
            return $this->redirectToRoute('biper_commande_comptoir', ['clientId' => $selectedClient->getId()]);
        }

        return $this->render('interfaces_admin/select_client.html.twig', [
            'form' => $form->createView(),
        ]);
    }
    #[Route('/management/list/commande/comptoir/{clientId}', name: 'biper_commande_comptoir')]
    public function showBiperCommande(string $clientId, UserRepository $userRepo): Response
    {
        // Récupérer le client par son ID
        $client = $userRepo->find($clientId);
        if (!$client) {
            throw $this->createNotFoundException('Client introuvable.');
        }
        return $this->render('interfaces_admin/ventes_comptoir.html.twig', [
            'clientId' => $clientId, // Passer le client ID à la vue
            'client' => $client,
        ]);
    }
    #[Route('/api/comptoir/{clientId}', name: 'api_comptoir', methods: ['POST'])]
    public function comptoirChaplet(
        CommandeRepository $commandeRepository,
        Request $request,
        string $clientId,
        CarteSimRepository $carteSimRepo,
        ChapeletRepository $chapeletRepo,
        EntityManagerInterface $entityManager,
        UserRepository $userRepo, // Ajouter le repository User
        ChapeletCodeFormatValidator $codeFormatValidator,
        ChapeletScanDetailsPresenter $scanDetailsPresenter,
        OrderNumberingService $orderNumbering,
        BundleReservation $reservation,
        \App\Service\SimPricing $pricing,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('counter_sale_'.$clientId, $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Le formulaire a expiré. Rouvrez la vente.'], 403);
        }
        $data = json_decode($request->getContent(), true);
        $chapeletCode = isset($data['chapeletCode']) && is_scalar($data['chapeletCode'])
            ? $codeFormatValidator->normalize((string) $data['chapeletCode'])
            : null;

        if (!$chapeletCode) {
            return $this->json(['error' => 'Le code chapelet est requis.'], 400);
        }

        // Recherche du chapelet par son code
        $chapelet = $chapeletRepo->findOneBy(['codeChapelet' => $chapeletCode]);

        if (!$chapelet) {
            return $this->json(['error' => 'Le chapelet est introuvable.'], 404);
        }

        // Vérifier si le chapelet est réservé
        if ($chapelet->isReserved()) {
            return $this->json(['error' => 'Le chapelet est déjà réservé.'], 400);
        }

        // Récupérer l'utilisateur correspondant à l'ID du client
        $client = $userRepo->findOneBy(['id' => $clientId]);

        if (!$client) {
            return $this->json(['error' => 'Client introuvable.'], 404);
        }

        try {
            return $reservation->run($client, $chapelet, function (array $cartesSim) use ($client, $chapelet, $orderNumbering, $entityManager, $scanDetailsPresenter, $pricing): JsonResponse {

                // Récupérer la dernière commande pour obtenir son numéro
                $newCode = $orderNumbering->nextNumber();

                // Créer une nouvelle commande
                $commande = new Commande();
                $commande->setNumero($newCode);  // Attribuer le nouveau numéro de commande
                $commande->setCodeClient($client->getCodeClient());
                $commande->setSimType($chapelet->getTypeCartes()->getNom());
                $commande->setTypeSim($chapelet->getTypeCartes());
                $commande->setQte(count($cartesSim));
                $commande->setQtevalidee(count($cartesSim));
                $unitPrice = $pricing->baseUnitPriceCents($chapelet->getTypeCartes()) / 100;
                $commande->setTotal(number_format(count($cartesSim) * $unitPrice, 2, '.', ''));
                $commande->setPriceBasis('ht')->setMontantHt(count($cartesSim) * $unitPrice);
                $commande->setStatus('validee');
                $commande->setCanalVente(Commande::CANAL_COMPTOIR);
                $commande->setCreatedAt(new \DateTimeImmutable());
                $commande->setUser($client);

                $entityManager->persist($commande);

                // Création des lignes de commande pour les cartes SIM
                foreach ($cartesSim as $carteSim) {
                    $this->createLigneCommande($entityManager, $carteSim, $commande, $client, $unitPrice);
                }

                // Marquer le chapelet comme réservé
                $chapelet->setReserved(true);
                $chapelet->setSoldBy($this->getUser()?->getNomResponsable());
                $entityManager->persist($chapelet);

                // BundleReservation flushes all stock and order changes together.

                return $this->json([
                    'success' => 'Commande créée et chapelet réservé avec succès.',
                    'lastScan' => $scanDetailsPresenter->present($chapelet, $cartesSim),
                ]);
            });
        } catch (\DomainException $error) {
            return $this->json(['error' => $error->getMessage()], 400);
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Le chapelet vient d’être traité par une autre opération. Actualisez les ventes avant de réessayer.'], 409);
        }
    }

    private function createLigneCommande(EntityManagerInterface $entityManager, CarteSim $carteSim, Commande $commande, User $client, float $unitPrice): void
    {
        $ligneCommande = new LignesCommande();
        $ligneCommande->setCartesSims($carteSim);
        $ligneCommande->setSerialNumber($carteSim->getSerialNumber());
        $ligneCommande->setCommande($commande);
        $ligneCommande->setNumeroCommande($commande->getNumero());
        $ligneCommande->setPrixUnitaire(number_format($unitPrice, 2, '.', ''));
        $ligneCommande->setTypeSim($carteSim->getType());
        $ligneCommande->setCreatedAt(new \DateTimeImmutable());

        // Marquer la carte SIM comme réservée et l'associer au client
        $carteSim->setReserved(true);
        $carteSim->setPurchasedBy($client); // Associer la carte SIM au client
        $carteSim->setUser($client); // Associer le client à la carte SIM
        $carteSim->setCanalVente('Vente Comptoir');
        $carteSim->setSoldBy($this->getUser()?->getNomResponsable());
        $entityManager->persist($ligneCommande);
        $entityManager->persist($carteSim);
    }
}
