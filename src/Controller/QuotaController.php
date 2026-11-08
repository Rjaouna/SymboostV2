<?php

namespace App\Controller;

use App\Entity\Quota;
use App\Form\QuotaType;
use App\Repository\QuotaRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;



#[IsGranted('ROLE_ADMIN')]
#[Route('/quota')]
final class QuotaController extends AbstractController
{
    #[Route(name: 'app_quota_index', methods: ['GET'])]
    public function index(QuotaRepository $quotaRepository): Response
    {
        $quotas = $quotaRepository->findAll();

        return $this->render('quota/index.html.twig', [
            'quotas' => $quotas,
        ]);
    }

    #[Route('/new', name: 'app_quota_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $quotum = new Quota();
        $form = $this->createForm(QuotaType::class, $quotum);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $quotum->setCode('q'.bin2hex(random_bytes(4)))->setDiscountPercentage($form->get('discountPercentage')->getData());

            $entityManager->persist($quotum);
            $entityManager->flush();

            $this->addFlash('success', 'Quota créé avec succès.');

            return $this->redirectToRoute('app_quota_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('quota/new.html.twig', [
            'quotum' => $quotum,
            'form' => $form->createView(),
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }


    #[Route('/{id}', name: 'app_quota_show', methods: ['GET'])]
    public function show(Quota $quotum): Response
    {
        return $this->render('quota/show.html.twig', [
            'quotum' => $quotum,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_quota_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Quota $quotum, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(QuotaType::class, $quotum);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->wrapInTransaction(function () use ($entityManager, $quotum, $form): void {
                $entityManager->lock($quotum, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                $quotum->setDiscountPercentage($form->get('discountPercentage')->getData());
            });

            return $this->redirectToRoute('app_quota_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('quota/edit.html.twig', [
            'quotum' => $quotum,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}', name: 'app_quota_delete', methods: ['POST'])]
    public function delete(Request $request, Quota $quotum, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete'.$quotum->getId(), $request->getPayload()->getString('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré.'], Response::HTTP_FORBIDDEN);
            }

            return $this->redirectToRoute('app_quota_index', [], Response::HTTP_SEE_OTHER);
        }

        if (!$quotum->getUsers()->isEmpty()) {
            $message = 'Ce quota est attribué à des comptes. Réattribuez-les avant de le supprimer.';
            if ($request->isXmlHttpRequest()) return $this->json(['success' => false, 'message' => $message], Response::HTTP_CONFLICT);
            $this->addFlash('warning', $message);
            return $this->redirectToRoute('app_quota_index', [], Response::HTTP_SEE_OTHER);
        }
        $entityManager->remove($quotum);
        $entityManager->flush();

        if ($request->isXmlHttpRequest()) {
            return $this->json(['success' => true, 'message' => 'Le quota a été supprimé.']);
        }

        return $this->redirectToRoute('app_quota_index', [], Response::HTTP_SEE_OTHER);
    }
}
