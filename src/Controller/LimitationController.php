<?php

namespace App\Controller;

use App\Entity\Limitation;
use App\Form\LimitationType;
use App\Repository\LimitationRepository;
use App\Service\TourTariffManager;
use Symfony\Component\Form\FormError;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

#[IsGranted('ROLE_ADMIN')]
#[Route('/limitation')]
final class LimitationController extends AbstractController
{
    #[Route(name: 'app_limitation_index', methods: ['GET'])]
    public function index(LimitationRepository $limitationRepository): Response
    {
        $limitations = $limitationRepository->findForAdministration();
        $groupedLimitations = [];
        foreach ($limitations as $limitation) {
            $type = $limitation->getTypeCarte();
            $key = $type?->getId() ?? 'orphan';
            $groupedLimitations[$key] ??= ['type' => $type, 'label' => $type?->getNom() ?? 'Type non renseigné', 'rules' => []];
            $groupedLimitations[$key]['rules'][] = $limitation;
        }

        return $this->render('limitation/index.html.twig', [
            'limitations' => $limitations,
            'groupedLimitations' => $groupedLimitations,
        ]);
    }

    #[Route('/new', name: 'app_limitation_new', methods: ['GET', 'POST'])]
    public function new(Request $request, TourTariffManager $tariffs): Response
    {
        $limitation = new Limitation();
        $form = $this->createForm(LimitationType::class, $limitation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $tariffs->save($limitation, $form->get('limite')->getData(), $form->get('prix')->getData());
                return $this->redirectToRoute('app_limitation_index', [], Response::HTTP_SEE_OTHER);
            } catch (\DomainException|UniqueConstraintViolationException $error) {
                $form->get('limite')->addError(new FormError($error instanceof \DomainException ? $error->getMessage() : 'Un palier existe déjà à ce seuil pour ce type.'));
            }
        }

        return $this->render('limitation/new.html.twig', [
            'limitation' => $limitation,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}', name: 'app_limitation_show', methods: ['GET'])]
    public function show(Limitation $limitation): Response
    {
        return $this->render('limitation/show.html.twig', [
            'limitation' => $limitation,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_limitation_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Limitation $limitation, TourTariffManager $tariffs): Response
    {
        $form = $this->createForm(LimitationType::class, $limitation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $tariffs->save($limitation, $form->get('limite')->getData(), $form->get('prix')->getData());
                return $this->redirectToRoute('app_limitation_index', [], Response::HTTP_SEE_OTHER);
            } catch (\DomainException|UniqueConstraintViolationException $error) {
                $form->get('limite')->addError(new FormError($error instanceof \DomainException ? $error->getMessage() : 'Un palier existe déjà à ce seuil pour ce type.'));
            }
        }

        return $this->render('limitation/edit.html.twig', [
            'limitation' => $limitation,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}', name: 'app_limitation_delete', methods: ['POST'])]
    public function delete(Request $request, Limitation $limitation, TourTariffManager $tariffs): Response
    {
        if (!$this->isCsrfTokenValid('delete' . $limitation->getId(), $request->getPayload()->getString('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré.'], Response::HTTP_FORBIDDEN);
            }

            return $this->redirectToRoute('app_limitation_index', [], Response::HTTP_SEE_OTHER);
        }

        try { $tariffs->remove($limitation); }
        catch (\DomainException $error) {
            if ($request->isXmlHttpRequest()) return $this->json(['success' => false, 'message' => $error->getMessage()], Response::HTTP_CONFLICT);
            $this->addFlash('warning', $error->getMessage());
            return $this->redirectToRoute('app_limitation_index', [], Response::HTTP_SEE_OTHER);
        }

        if ($request->isXmlHttpRequest()) {
            return $this->json(['success' => true, 'message' => 'La limitation a été supprimée.']);
        }

        return $this->redirectToRoute('app_limitation_index', [], Response::HTTP_SEE_OTHER);
    }
}
