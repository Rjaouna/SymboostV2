<?php

namespace App\Controller;

use App\Service\SerialNumberComparator;
use App\Entity\CarteSim;
use App\Form\CarteSimType;
use App\Repository\CarteSimRepository;
use App\Repository\ChapeletRepository;
use App\Repository\SimTypeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;



#[IsGranted('ROLE_ADMIN')]
#[Route('/carte/sim')]
final class CarteSimController extends AbstractController
{
    private SerialNumberComparator $serialNumberComparator;
    public function __construct(SerialNumberComparator $serialNumberComparator)
    {
        $this->serialNumberComparator = $serialNumberComparator;
    }
    #[Route(name: 'app_carte_sim_index', methods: ['GET'])]
    public function index(CarteSimRepository $carteSimRepository): Response
    {
        $hasMissingSerialNumbers = $this->serialNumberComparator->compareSerialNumbers();

        return $this->render('carte_sim/index.html.twig', [
            'carte_sims' => $carteSimRepository->findAll(),
            'hasMissingSerialNumbers' => $hasMissingSerialNumbers,
        ]);
    }

    #[Route('/cartesim05', name: 'app_cartesim05', methods: ['GET'])]
    public function cartesim05(CarteSimRepository $carteSimRepository): Response
    {
        $hasMissingSerialNumbers = $this->serialNumberComparator->compareSerialNumbers();

        return $this->render('carte_sim/cartesim05.html.twig', [
            'carte_sims' => $carteSimRepository->findBy(
                ['type' => 1],               // Condition WHERE
                [
                    'updatedAt' => 'DESC'
                ]      // Ensuite tri par updatedAt en ordre décroissant
            ),
            'hasMissingSerialNumbers' => $hasMissingSerialNumbers,
        ]);
    }

    #[Route('/cartesim10', name: 'app_cartesim10', methods: ['GET'])]
    public function cartesim10(CarteSimRepository $carteSimRepository): Response
    {
        $hasMissingSerialNumbers = $this->serialNumberComparator->compareSerialNumbers();

        return $this->render('carte_sim/cartesim10.html.twig', [
            'carte_sims' => $carteSimRepository->findBy(
                ['type' => 2],               // Condition WHERE
                [
                    'updatedAt' => 'DESC'
                ]      // Ensuite tri par updatedAt en ordre décroissant
            ),
            'hasMissingSerialNumbers' => $hasMissingSerialNumbers,
        ]);
    }

    #[Route('/cartesim15', name: 'app_cartesim15', methods: ['GET'])]
    public function cartesim15(CarteSimRepository $carteSimRepository): Response
    {
        $hasMissingSerialNumbers = $this->serialNumberComparator->compareSerialNumbers();

        return $this->render('carte_sim/cartesim15.html.twig', [
            'carte_sims' => $carteSimRepository->findBy(
                ['type' => 3],               // Condition WHERE
                [
                    'updatedAt' => 'DESC'
                ]      // Ensuite tri par updatedAt en ordre décroissant
            ),
            'hasMissingSerialNumbers' => $hasMissingSerialNumbers,
        ]);
    }

    #[Route('/cartesim20', name: 'app_cartesim20', methods: ['GET'])]
    public function cartesim20(CarteSimRepository $carteSimRepository): Response
    {
        $hasMissingSerialNumbers = $this->serialNumberComparator->compareSerialNumbers();

        return $this->render('carte_sim/cartesim20.html.twig', [
            'carte_sims' => $carteSimRepository->findBy(
                ['type' => 4],               // Condition WHERE
                [
                    'updatedAt' => 'DESC'
                ]      // Ensuite tri par updatedAt en ordre décroissant
            ),
            'hasMissingSerialNumbers' => $hasMissingSerialNumbers,
        ]);
    }

    #[Route('/cartesofferts', name: 'app_cartesofferts', methods: ['GET'])]
    public function cartesofferts(CarteSimRepository $carteSimRepository): Response
    {
        $hasMissingSerialNumbers = $this->serialNumberComparator->compareSerialNumbers();

        return $this->render('carte_sim/cartesofferts.html.twig', [
            'carte_sims' => $carteSimRepository->findBy(
                ['type' => 5],               // Condition WHERE
                [
                    'updatedAt' => 'DESC'
                ]      // Ensuite tri par updatedAt en ordre décroissant
            ),
            'hasMissingSerialNumbers' => $hasMissingSerialNumbers,
        ]);
    }

    #[Route(
        '/type/{code}',
        name: 'app_carte_sim_by_type',
        methods: ['GET'],
        requirements: ['code' => '[A-Za-z0-9_-]+'],
        priority: 20
    )]
    public function byType(
        string $code,
        Request $request,
        CarteSimRepository $carteSimRepository,
        SimTypeRepository $simTypeRepository
    ): Response {
        $simType = $simTypeRepository->findOneBy(['code' => $code]);

        if (!$simType) {
            $this->addFlash('warning', sprintf('Le type de carte SIM « %s » n’existe plus.', $code));

            return $this->redirectToRoute('app_carte_sim_types_block_index');
        }

        $prefix = strtoupper(trim((string) $request->query->get('prefix', '')));
        $availability = $this->readAvailability($request);
        $carteSims = $carteSimRepository->findStockByChapeletPrefix($prefix, $simType, $availability);

        return $this->render('carte_sim/by_type.html.twig', [
            'sim_type' => $simType,
            'carte_sims' => $carteSims,
            'code_prefix' => $prefix,
            'availability' => $availability,
            'hasMissingSerialNumbers' => $this->serialNumberComparator->compareSerialNumbers(),
        ]);
    }

    #[Route(
        '/stock/{prefix}',
        name: 'app_carte_sim_by_format',
        methods: ['GET'],
        requirements: ['prefix' => '[A-Za-z0-9_-]+'],
        priority: 20
    )]
    public function byFormat(
        string $prefix,
        Request $request,
        CarteSimRepository $carteSimRepository,
    ): Response {
        $prefix = strtoupper(trim($prefix));
        $availability = $this->readAvailability($request);

        return $this->render('carte_sim/by_format.html.twig', [
            'code_prefix' => $prefix,
            'availability' => $availability,
            'carte_sims' => $carteSimRepository->findStockByChapeletPrefix($prefix, null, $availability),
            'hasMissingSerialNumbers' => $this->serialNumberComparator->compareSerialNumbers(),
        ]);
    }

    #[Route(
        '/chapelets/{prefix}',
        name: 'app_chapelet_stock_list',
        methods: ['GET'],
        requirements: ['prefix' => '[A-Za-z0-9_-]+'],
        priority: 20
    )]
    public function chapeletStockList(
        string $prefix,
        Request $request,
        ChapeletRepository $chapeletRepository,
        SimTypeRepository $simTypeRepository,
    ): Response {
        $prefix = strtoupper(trim($prefix));
        $typeCode = trim($request->query->getString('type'));
        $simType = '' === $typeCode ? null : $simTypeRepository->findOneBy(['code' => $typeCode]);

        if ('' !== $typeCode && null === $simType) {
            $this->addFlash('warning', 'Le type de carte SIM demandé n’existe plus.');

            return $this->redirectToRoute('app_carte_sim_types_block_index');
        }

        return $this->render('chapelet/stock_list.html.twig', [
            'code_prefix' => $prefix,
            'sim_type' => $simType,
            'chapelets' => $chapeletRepository->findStockByPrefix($prefix, $simType),
        ]);
    }

    #[Route('/chapelet/{id}', name: 'app_chapelet_show', methods: ['GET'], requirements: ['id' => '\\d+'])]
    public function showChapelet(int $id, Request $request, ChapeletRepository $chapeletRepository): Response
    {
        $chapelet = $chapeletRepository->find($id);
        if ($chapelet === null) {
            $this->addFlash('warning', 'Ce chapelet n’existe plus ou a été supprimé.');

            return $this->redirectToRoute('app_carte_sim_types_block_index');
        }

        $returnPrefix = strtoupper(trim($request->query->getString('prefix')));
        $fallbackPrefix = $chapelet->getTypeCartes()?->getChapeletCodeFormat()?->getPrefixe()
            ?: substr(strtoupper((string) $chapelet->getCodeChapelet()), 0, 1);
        if (!preg_match('/^[A-Z0-9_-]+$/', $returnPrefix)
            || !str_starts_with(strtoupper((string) $chapelet->getCodeChapelet()), $returnPrefix)) {
            $returnPrefix = strtoupper($fallbackPrefix);
        }

        $returnTypeCode = trim($request->query->getString('type'));
        if ($returnTypeCode !== '' && !preg_match('/^[A-Za-z0-9_-]+$/', $returnTypeCode)) $returnTypeCode = '';
        if ($returnTypeCode !== '' && strcasecmp($returnTypeCode, (string) $chapelet->getTypeCartes()?->getCode()) !== 0) $returnTypeCode = '';

        $cards = $chapelet->getCartesSims()->toArray();
        usort($cards, static fn (CarteSim $left, CarteSim $right): int => strcmp((string) $left->getSerialNumber(), (string) $right->getSerialNumber()));

        return $this->render('chapelet/show.html.twig', [
            'chapelet' => $chapelet,
            'cartes' => $cards,
            'return_prefix' => $returnPrefix,
            'return_type_code' => $returnTypeCode,
        ]);
    }

    #[Route('/new', name: 'app_carte_sim_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, \App\Service\StockCardEditor $stock): Response
    {
        $carteSim = new CarteSim();
        $form = $this->createForm(CarteSimType::class, $carteSim);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try { $stock->store([$carteSim]); }
            catch (\DomainException $error) {
                $form->addError(new \Symfony\Component\Form\FormError($error->getMessage()));
                return $this->render('carte_sim/new.html.twig', ['carte_sim' => $carteSim, 'form' => $form], new Response(status: 422));
            }

            return $this->redirectToRoute('app_carte_sim_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('carte_sim/new.html.twig', [
            'carte_sim' => $carteSim,
            'form' => $form,
        ]);
    }

    #[Route(
        '/{legacyCode}',
        name: 'app_carte_sim_legacy_type',
        methods: ['GET'],
        requirements: ['legacyCode' => '[A-Za-z][A-Za-z0-9_-]*']
    )]
    public function legacyType(string $legacyCode, SimTypeRepository $simTypeRepository): Response
    {
        $normalizedLegacyCode = self::normalizeTypeIdentifier($legacyCode);

        foreach ($simTypeRepository->findAll() as $simType) {
            if (
                self::normalizeTypeIdentifier($simType->getCode()) === $normalizedLegacyCode
                || self::normalizeTypeIdentifier($simType->getNom()) === $normalizedLegacyCode
            ) {
                return $this->redirectToRoute('app_carte_sim_by_type', [
                    'code' => $simType->getCode(),
                ]);
            }
        }

        $this->addFlash('warning', sprintf('Le type de carte SIM « %s » n’existe pas.', $legacyCode));

        return $this->redirectToRoute('app_carte_sim_types_block_index');
    }

    #[Route('/{id}', name: 'app_carte_sim_show', methods: ['GET'], requirements: ['id' => '\\d+'])]
    public function show(int $id, CarteSimRepository $carteSimRepository): Response
    {
        $carteSim = $carteSimRepository->find($id);

        if (!$carteSim) {
            $this->addFlash('warning', 'Cette carte SIM n’existe plus ou a été supprimée.');

            return $this->redirectToRoute('app_carte_sim_types_block_index');
        }

        return $this->render('carte_sim/show.html.twig', [
            'carte_sim' => $carteSim,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_carte_sim_edit', methods: ['GET', 'POST'], requirements: ['id' => '\\d+'])]
    public function edit(
        int $id,
        Request $request,
        CarteSimRepository $carteSimRepository,
        EntityManagerInterface $entityManager,
        \App\Service\StockCardEditor $stock,
    ): Response
    {
        $carteSim = $carteSimRepository->find($id);

        if (!$carteSim) {
            $this->addFlash('warning', 'Cette carte SIM n’existe plus ou a été supprimée.');

            return $this->redirectToRoute('app_carte_sim_types_block_index');
        }

        $form = $this->createForm(CarteSimType::class, $carteSim);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try { $stock->store([$carteSim]); }
            catch (\DomainException $error) {
                $form->addError(new \Symfony\Component\Form\FormError($error->getMessage()));
                return $this->render('carte_sim/edit.html.twig', ['carte_sim' => $carteSim, 'form' => $form], new Response(status: 422));
            }

            return $this->redirectToRoute('app_carte_sim_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('carte_sim/edit.html.twig', [
            'carte_sim' => $carteSim,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_carte_sim_delete', methods: ['POST'], requirements: ['id' => '\\d+'])]
    public function delete(
        int $id,
        Request $request,
        CarteSimRepository $carteSimRepository,
        EntityManagerInterface $entityManager,
        \App\Service\StockCardEditor $stock,
    ): Response
    {
        $carteSim = $carteSimRepository->find($id);

        if (!$carteSim) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => 'Cette carte SIM n’existe plus ou a déjà été supprimée.'], Response::HTTP_NOT_FOUND);
            }

            $this->addFlash('warning', 'Cette carte SIM n’existe plus ou a déjà été supprimée.');

            return $this->redirectToRoute('app_carte_sim_types_block_index');
        }

        if (!$this->isCsrfTokenValid('delete'.$carteSim->getId(), $request->getPayload()->getString('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré.'], Response::HTTP_FORBIDDEN);
            }

            return $this->redirectToRoute('app_carte_sim_index', [], Response::HTTP_SEE_OTHER);
        }

        try { $stock->remove($carteSim); }
        catch (\DomainException $error) {
            if ($request->isXmlHttpRequest()) return $this->json(['success' => false, 'message' => $error->getMessage()], Response::HTTP_CONFLICT);
            $this->addFlash('warning', $error->getMessage());
            return $this->redirectToRoute('app_carte_sim_index', [], Response::HTTP_SEE_OTHER);
        }

        if ($request->isXmlHttpRequest()) {
            return $this->json(['success' => true, 'message' => 'La carte SIM a été supprimée.']);
        }

        return $this->redirectToRoute('app_carte_sim_index', [], Response::HTTP_SEE_OTHER);
    }

    private static function normalizeTypeIdentifier(?string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($value ?? '')) ?? '';
    }

    private function readAvailability(Request $request): ?string
    {
        $availability = $request->query->getString('availability');

        return in_array($availability, ['available', 'reserved'], true) ? $availability : null;
    }
}
