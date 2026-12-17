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
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use App\Repository\LignesCommandeRepository;
use Symfony\Component\HttpFoundation\Request;
use App\Email\ManagedMailer;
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



        $form = $this->createForm(ClientSelectAdvincedType::class, null, ['client_query_builder' => fn () => $workspace->clientQuery($this->isGranted('ROLE_ADMIN') ? null : $this->getUser()->getUserIdentifier(), 'all')]);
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
        $form = $this->createForm(ClientSelectAdvincedType::class, null, ['client_query_builder' => fn () => $workspace->clientQuery($this->isGranted('ROLE_ADMIN') ? null : $this->getUser()->getUserIdentifier(), 'all')]);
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
        $tour = $workspace->assertClientAccess($client);

        return $this->render('interfaces_admin/advinced/ventes_comptoir.html.twig', [
            'clientId' => $clientId,
            'client' => $client,
            'client_card' => ['id' => $client->getId(), 'company' => $client->getNomSociete(), 'name' => $client->getNomResponsable(),
                'code' => $client->getCodeClient(), 'address' => $client->getAdresse(), 'latitude' => $client->getLatitude(),
                'longitude' => $client->getLongitude(), 'tourId' => $tour?->getId()],
            'active_tour' => $tour,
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
        ManagedMailer $mailer,
        LoggerInterface $logger,
        ChapeletCodeFormatValidator $codeFormatValidator,
        ChapeletScanDetailsPresenter $scanDetailsPresenter,
        OrderNumberingService $orderNumbering,
        CommercialWorkspace $workspace,
        BundleReservation $reservation,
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

        $notification = null;
        $notificationValues = [];
        try {
            $result = $reservation->run($client, $chapelet, function (array $cartesSim) use ($client, $chapelet, $workspace, $usageRepository, $orderNumbering, $entityManager, $scanDetailsPresenter, $tourPricing, $assignedTour, &$notification, &$notificationValues): JsonResponse {
                // Recheck assignments after acquiring the account lock.
                if ($client->getTournee()) $entityManager->refresh($client->getTournee(), \Doctrine\DBAL\LockMode::PESSIMISTIC_READ);
                $tournee = $workspace->assertClientAccess($client);
                if ($tournee?->getId() !== $assignedTour?->getId()) throw new \DomainException('L’affectation du client a changé. Rouvrez la vente avant de scanner.');
                $usages = $tournee ? $usageRepository->findBy(['user' => $client, 'type' => $chapelet->getTypeCartes()], ['id' => 'ASC']) : [];
                $currentUsage = 0;
                foreach ($usages as $existing) {
                    $entityManager->refresh($existing, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                    if ($existing->getConsomation() < 0) throw new \DomainException('La consommation de tournée doit être vérifiée.');
                    $currentUsage += $existing->getConsomation();
                }
                $usage = $usages[0] ?? null;
                if ($tournee && $usage === null) {
                    $usage = (new Usage())->setUser($client)->setType($chapelet->getTypeCartes())->setConsomation(0);
                    $entityManager->persist($usage);
                }
                $additionalUsage = count($cartesSim);
                $quote = $tourPricing->quote($client, $tournee, $chapelet->getTypeCartes(), $currentUsage, $additionalUsage);
                if ($tournee && $chapelet->getTypeCartes()->isGiftOnly()) {
                    if ($quote['remainingChapelets'] === 0) {
                        // Only prepare the notification here. Sending happens after commit.
                        $notificationValues = ['commercial' => $this->getUser()->getNomResponsable(), 'quantite' => $chapelet->getTypeCartes()->getQuotaSimOffertes(), 'type' => $chapelet->getTypeCartes()->getNom(), 'client' => $client->getNomSociete(), 'date' => (new \DateTimeImmutable())->format('d/m/Y')];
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
                $commande->setFieldTariff($quote['tariff']);
                $commande->setFieldCounterGeneration($usage?->getCounterGeneration());
                $commande->setCreatedAt(new \DateTimeImmutable());
                $commande->setUser($client);

                $entityManager->persist($commande);

                // Création des lignes de commande pour les cartes SIM
                foreach ($cartesSim as $index => $carteSim) {
                    $this->createLigneCommande($entityManager, $carteSim, $commande, $client, $quote['unitPricesCents'][$index]);
                }

                // Mettre à jour l'usage de l'utilisateur
                if ($tournee && $usage) {
                    $usage->setConsomation($usage->getConsomation() + $additionalUsage);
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
                    'tariff' => $quote['tariff'] === null ? null : ['orderNumber' => $newCode, ...$quote['tariff']],
                    'lastScan' => $scanDetailsPresenter->present($chapelet, $cartesSim),
                ]);
            });
        } catch (\DomainException $error) {
            return $this->json(['error' => $error->getMessage()], 400);
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Le chapelet vient d’être traité par une autre opération. Actualisez les ventes avant de réessayer.'], 409);
        }
        if ($notification !== null) {
            try { $mailer->send('delivery.gifts', $notification, $notificationValues); }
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
