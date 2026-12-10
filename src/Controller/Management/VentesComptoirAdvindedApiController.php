<?php

namespace App\Controller\Management;

use App\Entity\User;
use App\Entity\Usage;

use App\Entity\CarteSim;
use App\Entity\Commande;
use App\Entity\Limitation;
use Psr\Log\LoggerInterface;
use App\Entity\LignesCommande;
use Symfony\Component\Mime\Email;
use App\Repository\UserRepository;
use App\Repository\UsageRepository;
use App\Repository\SimTypeRepository;
use App\Form\ClientSelectAdvincedType;
use App\Repository\CarteSimRepository;
use App\Repository\ChapeletRepository;
use App\Repository\CommandeRepository;
use App\Repository\LimitationRepository;
use App\Service\ChapeletCodeFormatValidator;
use App\Service\ChapeletScanDetailsPresenter;
use App\Service\OrderNumberingService;
use App\Service\CommercialWorkspace;
use App\Service\CommercialDeliverySummary;
use App\Service\BundleReservation;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\LignesCommandeRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

#[IsGranted('ROLE_COMMERCIAL')]
class VentesComptoirAdvindedApiController extends AbstractController
{


    #[Route('/advinced/select-client', name: 'select_advinced_client')]
    public function selectClient(Request $request, CommercialWorkspace $workspace): Response
    {



        $form = $this->createForm(ClientSelectAdvincedType::class, null, ['client_query_builder' => fn () => $workspace->clientQuery($this->isGranted('ROLE_ADMIN') ? null : $this->getUser()->getUserIdentifier())]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selectedClient = $form->get('client')->getData();
            return $this->redirectToRoute('advinced_biper_commande_comptoir', ['clientId' => $selectedClient->getId()]);
        }

        return $this->render('interfaces_admin/advinced/select_client.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/commercial/advinced/select-client', name: 'select_advinced_client_for_commercial')]
    public function selectClientForCommercial(Request $request, CommercialWorkspace $workspace): Response
    {
        $form = $this->createForm(ClientSelectAdvincedType::class, null, ['client_query_builder' => fn () => $workspace->clientQuery($this->isGranted('ROLE_ADMIN') ? null : $this->getUser()->getUserIdentifier())]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selectedClient = $form->get('client')->getData();
            return $this->redirectToRoute('advinced_biper_commande_comptoir', ['clientId' => $selectedClient->getId()]);
        }

        return $this->render('interfaces_commercial/select_client.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/management/advinced/list/commande/comptoir/s45{clientId}214', name: 'advinced_biper_commande_comptoir')]
    public function showBiperCommande(string $clientId, UserRepository $userRepo, CommercialWorkspace $workspace, CommercialDeliverySummary $summaries): Response
    {


        $client = $userRepo->find($clientId);

        if (!$client) {
            throw $this->createNotFoundException('Client introuvable.');
        }
        $workspace->assertClientAccess($client);

        return $this->render('interfaces_admin/advinced/ventes_comptoir.html.twig', [
            'clientId' => $clientId,
            'client' => $client,
            'initial_sales' => $workspace->sales($client, $this->getUser()),
            'delivery_summary' => $summaries->forClient($client, $this->getUser()),
        ]);
    }

    #[Route('/advinced/api/comptoir/{clientId}', name: 'advinced_api_comptoir', methods: ['POST'])]
    public function comptoirChaplet(
        CommandeRepository $commandeRepository,
        Request $request,
        string $clientId,
        CarteSimRepository $carteSimRepo,
        ChapeletRepository $chapeletRepo,
        EntityManagerInterface $entityManager,
        UserRepository $userRepo,
        UsageRepository $usageRepository,
        MailerInterface $mailer,
        LoggerInterface $logger,
        ChapeletCodeFormatValidator $codeFormatValidator,
        ChapeletScanDetailsPresenter $scanDetailsPresenter,
        OrderNumberingService $orderNumbering,
        CommercialWorkspace $workspace,
        BundleReservation $reservation,
        CommercialDeliverySummary $summaries,
        \App\Service\FieldSalePricing $tourPricing,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('commercial_delivery_'.$clientId, $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Le formulaire a expiré. Rouvrez la livraison.'], 403);
        }
        $client = $userRepo->find($clientId);
        if (!$client) return $this->json(['error' => 'Client introuvable.'], 404);
        $assignedTour = $workspace->assertClientAccess($client);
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

        $tournee = $assignedTour;
        if (!$tournee) {
            return $this->json(['error' => 'Aucune tournée associée au client.'], 404);
        }

        $notification = null;
        try {
            $result = $reservation->run($client, $chapelet, function (array $cartesSim) use ($client, $chapelet, $workspace, $usageRepository, $orderNumbering, $entityManager, $scanDetailsPresenter, $summaries, $tourPricing, &$notification): JsonResponse {
                // Recheck assignments after acquiring the account lock.
                $tournee = $workspace->assertClientAccess($client);
                if (!$tournee) throw new \DomainException('Aucune tournée associée au client.');
                $entityManager->refresh($tournee, \Doctrine\DBAL\LockMode::PESSIMISTIC_READ);
                if ($tournee->getStatus() === 'closed') throw new \DomainException('Cette tournée est clôturée. Rouvrez la liste des clients.');
                $workspace->assertClientAccess($client);
                $usages = $usageRepository->findBy(['user' => $client, 'type' => $chapelet->getTypeCartes()], ['id' => 'ASC']);
                $currentUsage = 0;
                foreach ($usages as $existing) {
                    $entityManager->refresh($existing);
                    if ($existing->getConsomation() < 0) throw new \DomainException('La consommation de tournée doit être vérifiée.');
                    $currentUsage += $existing->getConsomation();
                }
                $usage = $usages[0] ?? null;
                $additionalUsage = count($cartesSim);
                $quote = $tourPricing->quote($client, $tournee, $chapelet->getTypeCartes(), $currentUsage, $additionalUsage);
                if ($chapelet->getTypeCartes()->isGiftOnly()) {
                    if ($quote['remainingChapelets'] === 0) {
                        if ($summaries->forClient($client, $this->getUser())['gift']['remaining'] === count($cartesSim)) {
                            $client->setDelivered(true)->setLastVisite(new \DateTimeImmutable())->setTournee(null);
                            $allDelivered = true;
                            foreach ($tournee->getClients() as $other) if ($other !== $client && !$other->isDelivered()) $allDelivered = false;
                            if ($allDelivered) $tournee->setCompleted(true);
                        }
                        // Only prepare the notification here. Sending happens after commit.
                        $notification = (new Email())->from('service@sym-boost.com')->to('promobile59810@gmail.com')
                            ->subject('Quota de Chapelets Atteint')
                            ->text(sprintf('Le commercial %s a livré %d chapelets offerts de %s pour %s le %s.',
                                $this->getUser()->getNomResponsable(), $chapelet->getTypeCartes()->getQuotaSimOffertes(),
                                $chapelet->getTypeCartes()->getNom(), $client->getNomSociete(), (new \DateTimeImmutable())->format('d/m/Y')));
                    }
                }

                $totalPrice = $quote['totalCents'] / 100;

                // Générer un nouveau numéro de commande
                $newCode = $orderNumbering->nextNumber();

                // Créer une nouvelle commande
                $commande = new Commande();
                $commande->setNumero($newCode);  // Attribuer le nouveau numéro de commande
                $commande->setCodeClient($client->getCodeClient());
                $commande->setSimType($chapelet->getTypeCartes()->getNom());
                $commande->setTypeSim($chapelet->getTypeCartes());
                $commande->setQte(count($cartesSim));
                $commande->setQtevalidee(count($cartesSim));
                $commande->setTotal(number_format($totalPrice, 2, '.', ''));
                $commande->setMontantHt($totalPrice); // Vous pouvez ajuster en fonction de la TVA
                $commande->setStatus('validee');
                $commande->setCanalVente(Commande::CANAL_TERRAIN);
                $soldByUser = $this->getUser();
                $commande->setSoldBy($soldByUser->getNomResponsable());
                $commande->setFieldSeller($soldByUser);
                $commande->setFieldTour($tournee)->setFieldGift($quote['offered'])->setFieldReferenceCents($quote['referenceCents']);
                $commande->setCreatedAt(new \DateTimeImmutable());
                $commande->setUser($client);

                $entityManager->persist($commande);

                // Création des lignes de commande pour les cartes SIM
                foreach ($cartesSim as $index => $carteSim) {
                    $this->createLigneCommande($entityManager, $carteSim, $commande, $client, $quote['unitPricesCents'][$index]);
                }

                // Mettre à jour l'usage de l'utilisateur
                if ($usage) {
                    $usage->setConsomation($usage->getConsomation() + $additionalUsage);
                } else {
                    $usage = new Usage();
                    $usage->setUser($client);
                    $usage->setType($chapelet->getTypeCartes());
                    $usage->setConsomation($additionalUsage);
                    $entityManager->persist($usage);
                }

                // Marquer le chapelet comme réservé
                $chapelet->setReserved(true);
                $soldByUser = $this->getUser();
                $chapelet->setSoldBy($soldByUser->getNomResponsable());
                $entityManager->persist($chapelet);

                // BundleReservation flushes all stock and order changes together.

                return $this->json([
                    'success' => $quote['offered'] ? 'Chapelet offert ! Aucun montant à régler pour ce scan.' : 'Commande créée et chapelet réservé avec succès.',
                    'gift' => $quote['offered'] ? ['orderNumber' => $newCode, 'remainingChapelets' => $quote['remainingChapelets']] : null,
                    'lastScan' => $scanDetailsPresenter->present($chapelet, $cartesSim),
                ]);
            });
        } catch (\DomainException $error) {
            return $this->json(['error' => $error->getMessage()], 400);
        }
        if ($notification !== null) {
            try { $mailer->send($notification); }
            catch (\Throwable $error) { $logger->error('Notification de livraison non envoyée après enregistrement.', ['exception' => $error]); }
        }
        return $result;
    }

    private function createLigneCommande(
        EntityManagerInterface $entityManager,
        CarteSim $carteSim,
        Commande $commande,
        User $client,
        int $unitPriceCents,
    ): void {
        $prixUnitaire = number_format($unitPriceCents / 100, 2, '.', '');

        $ligneCommande = new LignesCommande();
        $ligneCommande->setCartesSims($carteSim);
        $ligneCommande->setSerialNumber($carteSim->getSerialNumber());
        $ligneCommande->setCommande($commande);
        $ligneCommande->setNumeroCommande($commande->getNumero());
        $ligneCommande->setPrixUnitaire($prixUnitaire);
        $ligneCommande->setTypeSim($carteSim->getType());
        $ligneCommande->setCreatedAt(new \DateTimeImmutable());

        // Marquer la carte SIM comme réservée et l'associer au client
        $carteSim->setReserved(true);
        $carteSim->setPurchasedBy($client); // Associer la carte SIM au client
        $carteSim->setUser($client); // Associer le client à la carte SIM
        $carteSim->setCanalVente('Vente Terrain');
        $soldByUser = $this->getUser();
        $carteSim->setSoldBy($soldByUser->getNomResponsable());

        $entityManager->persist($ligneCommande);
        $entityManager->persist($carteSim);
    }

}
