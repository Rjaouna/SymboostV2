<?php

namespace App\Controller;

use App\Entity\Commande;
use App\Form\CommandeType;
use App\Repository\CommandeRepository;
use App\Repository\ZoneRepository;
use App\Service\OrderChannelWorkspace;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted('ROLE_ADMIN')]
#[Route('/commande')]
final class CommandeController extends AbstractController
{
    private const FIRST_PAGE_SIZE = 20;
    private const NEXT_PAGE_SIZE = 5;

    #[Route(name: 'app_commande_index', methods: ['GET'])]
    public function index(
        Request $request,
        CommandeRepository $commandeRepository,
        ZoneRepository $zoneRepository,
        OrderChannelWorkspace $workspace,
    ): Response
    {
        $group = $request->query->getString('group');
        if ($group !== '' && !isset(OrderChannelWorkspace::CHANNELS[$group])) throw $this->createNotFoundException();
        $zoneKey = $request->query->getString('zone');
        if ($group !== '' && $zoneKey !== '' && $zoneKey !== 'unknown' && OrderChannelWorkspace::zoneId($zoneKey) === null) throw $this->createNotFoundException();
        if (($group !== '' && $zoneKey === '') || ($group === '' && $request->query->count() === 0)) {
            $channels = $workspace->overview();
            return $this->render('commande/channels.html.twig', ['channels' => $channels, 'group' => $group ?: null, 'channel_labels' => OrderChannelWorkspace::CHANNELS]);
        }
        $filters = $this->readFilters($request);
        $filters['channelGroup'] = $group ?: null;
        if ($group !== '' && $zoneKey === 'unknown') $filters['unknownZone'] = true;
        $zoneLabel = null;
        if ($group !== '' && $zoneKey !== '' && $zoneKey !== 'unknown') {
            $zoneId = OrderChannelWorkspace::zoneId($zoneKey);
            $zone = $zoneRepository->find($zoneId);
            if (!$zone) throw $this->createNotFoundException('Zone introuvable.');
            $filters['zone'] = $zoneId;
            $zoneLabel = $zone->getNom();
        }
        $total = $commandeRepository->countForOperations($filters);
        $pagination = $this->buildPagination($total, max(1, $request->query->getInt('page', 1)));

        return $this->render('commande/index.html.twig', [
            'commandes' => $commandeRepository->findForOperations($filters, $pagination['limit'], $pagination['offset']),
            'summary' => $commandeRepository->getOperationsSummary($filters),
            'total_ht_cents' => $workspace->filteredHt($filters, $total),
            'channel_group' => $group ?: null,
            'channel_labels' => OrderChannelWorkspace::CHANNELS,
            'zone_label' => $zoneLabel ?? ($zoneKey === 'unknown' ? 'Zone non renseignée' : null),
            'filters' => $filters,
            'filter_options' => [
                'zones' => $zoneRepository->findBy([], ['nom' => 'ASC']),
                'commercials' => $commandeRepository->findDistinctSalesPeople(),
            ],
            'pagination' => $pagination,
        ]);
    }

    /**
     * @return array{page: int, limit: int, offset: int, total: int, loaded: int, has_more: bool, next_page: ?int}
     */
    private function buildPagination(int $total, int $requestedPage): array
    {
        if (0 === $total) {
            return [
                'page' => 1,
                'limit' => self::FIRST_PAGE_SIZE,
                'offset' => 0,
                'total' => 0,
                'loaded' => 0,
                'has_more' => false,
                'next_page' => null,
            ];
        }

        $page = max(1, $requestedPage);
        $limit = 1 === $page ? self::FIRST_PAGE_SIZE : self::NEXT_PAGE_SIZE;
        $offset = 1 === $page ? 0 : self::FIRST_PAGE_SIZE + (($page - 2) * self::NEXT_PAGE_SIZE);

        if ($offset >= $total) {
            $page = max(1, (int) ceil(($total - self::FIRST_PAGE_SIZE) / self::NEXT_PAGE_SIZE) + 1);
            $limit = 1 === $page ? self::FIRST_PAGE_SIZE : self::NEXT_PAGE_SIZE;
            $offset = 1 === $page ? 0 : self::FIRST_PAGE_SIZE + (($page - 2) * self::NEXT_PAGE_SIZE);
        }

        $loaded = min($total, $offset + $limit);

        return [
            'page' => $page,
            'limit' => $limit,
            'offset' => $offset,
            'total' => $total,
            'loaded' => $loaded,
            'has_more' => $loaded < $total,
            'next_page' => $loaded < $total ? $page + 1 : null,
        ];
    }

    /**
     * @return array{search: string, status: ?string, zone: ?int, canal: ?string, billed: ?string, commercial: ?string, dateFrom: ?\DateTimeImmutable, dateTo: ?\DateTimeImmutable}
     */
    private function readFilters(Request $request): array
    {
        $status = $request->query->getString('status');
        $canal = $request->query->getString('canal');
        $billed = $request->query->getString('billed');
        $commercial = trim($request->query->getString('commercial'));

        return [
            'search' => trim($request->query->getString('search')),
            'status' => in_array($status, ['en_attente', 'en_cours', 'validee', 'livree', 'annulee'], true) ? $status : null,
            'zone' => ctype_digit($request->query->getString('zone')) ? ((int) $request->query->getString('zone') ?: null) : null,
            'canal' => in_array($canal, [Commande::CANAL_COMPTOIR, Commande::CANAL_TERRAIN, Commande::CANAL_CLIENT], true) ? $canal : null,
            'billed' => in_array($billed, ['yes', 'no'], true) ? $billed : null,
            'commercial' => '' !== $commercial ? $commercial : null,
            'dateFrom' => $this->readDate($request->query->getString('date_from')),
            'dateTo' => $this->readDate($request->query->getString('date_to')),
        ];
    }

    private function readDate(string $value): ?\DateTimeImmutable
    {
        if ('' === $value) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();

        if (false === $date || (false !== $errors && (0 < $errors['warning_count'] || 0 < $errors['error_count']))) {
            return null;
        }

        return $date;
    }

    #[Route('/new', name: 'app_commande_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $commande = new Commande();
        $form = $this->createForm(CommandeType::class, $commande);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($commande);
            $entityManager->flush();

            return $this->redirectToRoute('app_commande_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('commande/new.html.twig', [
            'commande' => $commande,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_commande_show', methods: ['GET'])]
    public function show(Commande $commande, EntityManagerInterface $manager): Response
    {
        return $this->render('commande/show.html.twig', [
            'commande' => $commande,
            'delivery_link' => $manager->getRepository(\App\Entity\InvoiceOrderLink::class)->findOneBy(['order' => $commande]),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_commande_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Commande $commande, EntityManagerInterface $entityManager): Response
    {
        if (!$commande->getRequestedItems()->isEmpty()) {
            $this->addFlash('warning', 'Le détail de cette commande est fixé à sa confirmation. Utilisez la préparation pour valider les cartes.');
            return $this->redirectToRoute('app_commande_show', ['id' => $commande->getId()]);
        }
        $form = $this->createForm(CommandeType::class, $commande);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_commande_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('commande/edit.html.twig', [
            'commande' => $commande,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_commande_delete', methods: ['POST'])]
    public function delete(Request $request, Commande $commande, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete'.$commande->getId(), $request->getPayload()->getString('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré.'], Response::HTTP_FORBIDDEN);
            }

            return $this->redirectToRoute('app_commande_index', [], Response::HTTP_SEE_OTHER);
        }

        $entityManager->remove($commande);
        $entityManager->flush();

        if ($request->isXmlHttpRequest()) {
            return $this->json(['success' => true, 'message' => 'La commande a été supprimée.']);
        }

        return $this->redirectToRoute('app_commande_index', [], Response::HTTP_SEE_OTHER);
    }
}
