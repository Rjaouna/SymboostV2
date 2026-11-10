<?php

namespace App\Controller\Configuration;

use App\Entity\ChapeletCodeFormat;
use App\Form\ChapeletCodeFormatType;
use App\Repository\ChapeletCodeFormatRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/configuration/formats-chapelets')]
final class ChapeletCodeFormatController extends AbstractController
{
    public function __construct(private readonly ChapeletCodeFormatRepository $formats) {}

    #[Route('', name: 'app_chapelet_code_format_index', methods: ['GET'])]
    public function index(ChapeletCodeFormatRepository $repository): Response
    {
        $formats = $repository->findBy([], ['prefixe' => 'ASC']);
        return $this->render('chapelet_code_format/index.html.twig', ['formats' => $formats, 'deletion_reasons' => $repository->deletionReasonsFor($formats)]);
    }

    #[Route('/new', name: 'app_chapelet_code_format_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $format = new ChapeletCodeFormat();
        $form = $this->createForm(ChapeletCodeFormatType::class, $format, [
            'action' => $this->generateUrl('app_chapelet_code_format_new'),
            'method' => 'POST',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->persist($format);
                $entityManager->flush();

                if ($request->isXmlHttpRequest()) {
                    return $this->json($this->formatSavedPayload($format, 'created'));
                }

                $this->addFlash('success', sprintf('Le format %s est disponible.', $format->getNom()));

                return $this->redirectToRoute('app_chapelet_code_format_index', [], Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                $form->get('prefixe')->addError(new FormError('Ce préfixe est déjà utilisé par un autre format.'));
            }
        }

        if ($request->isXmlHttpRequest()) {
            return $this->renderModalForm($format, $form->createView(), 'Ajouter un format de chapelet', 'Enregistrer le format', $form->isSubmitted());
        }

        return $this->render('chapelet_code_format/new.html.twig', ['format' => $format, 'form' => $form]);
    }

    #[Route('/{id}/edit', name: 'app_chapelet_code_format_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ChapeletCodeFormat $format, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ChapeletCodeFormatType::class, $format, [
            'action' => $this->generateUrl('app_chapelet_code_format_edit', ['id' => $format->getId()]),
            'method' => 'POST',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->flush();

                if ($request->isXmlHttpRequest()) {
                    return $this->json($this->formatSavedPayload($format, 'updated'));
                }

                $this->addFlash('success', sprintf('Le format %s a été mis à jour.', $format->getNom()));

                return $this->redirectToRoute('app_chapelet_code_format_index', [], Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                $form->get('prefixe')->addError(new FormError('Ce préfixe est déjà utilisé par un autre format.'));
            }
        }

        if ($request->isXmlHttpRequest()) {
            return $this->renderModalForm($format, $form->createView(), 'Modifier le format de chapelet', 'Mettre à jour', $form->isSubmitted());
        }

        return $this->render('chapelet_code_format/edit.html.twig', ['format' => $format, 'form' => $form]);
    }

    #[Route('/{id}/activation', name: 'app_chapelet_code_format_toggle', methods: ['POST'])]
    public function toggle(Request $request, ChapeletCodeFormat $format, EntityManagerInterface $entityManager): JsonResponse
    {
        if (!$this->isCsrfTokenValid('toggle_chapelet_code_format_' . $format->getId(), $request->getPayload()->getString('_token'))) {
            return $this->json(['message' => 'Le jeton de sécurité a expiré.'], Response::HTTP_FORBIDDEN);
        }

        $format->setActif(!$format->isActif());
        $entityManager->flush();

        return $this->json([
            'active' => $format->isActif(),
            'message' => sprintf('Le format %s est désormais %s.', $format->getPrefixe(), $format->isActif() ? 'actif' : 'inactif'),
        ]);
    }

    #[Route('/{id}', name: 'app_chapelet_code_format_delete', methods: ['POST'])]
    public function delete(Request $request, ChapeletCodeFormat $format, ChapeletCodeFormatRepository $repository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete_chapelet_code_format_' . $format->getId(), $request->getPayload()->getString('_token'))) {
            if ($request->isXmlHttpRequest()) return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré.'], Response::HTTP_FORBIDDEN);
            $this->addFlash('danger', 'La demande de suppression a expiré.');

            return $this->redirectToRoute('app_chapelet_code_format_index', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $reason = $entityManager->wrapInTransaction(function () use ($format, $repository, $entityManager): ?string {
                $entityManager->refresh($format, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                if ($reason = $repository->deletionReason($format)) return $reason;
                $entityManager->remove($format);
                return null;
            });
        } catch (\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException) {
            $reason = 'Ce format vient d’être rattaché à un type de carte. Il ne peut pas être supprimé.';
        }
        if ($reason !== null) {
            if ($request->isXmlHttpRequest()) return $this->json(['success' => false, 'message' => $reason], Response::HTTP_CONFLICT);
            $this->addFlash('warning', $reason);
            return $this->redirectToRoute('app_chapelet_code_format_index', [], Response::HTTP_SEE_OTHER);
        }
        if ($request->isXmlHttpRequest()) return $this->json(['success' => true, 'message' => 'Le format a été supprimé.']);
        $this->addFlash('success', 'Le format a été supprimé.');

        return $this->redirectToRoute('app_chapelet_code_format_index', [], Response::HTTP_SEE_OTHER);
    }

    /** @param \Symfony\Component\Form\FormView<array<string, mixed>> $form */
    private function renderModalForm(ChapeletCodeFormat $format, \Symfony\Component\Form\FormView $form, string $title, string $buttonLabel, bool $hasErrors): Response
    {
        return $this->render('chapelet_code_format/_modal_form.html.twig', [
            'format' => $format,
            'form' => $form,
            'modal_title' => $title,
            'button_label' => $buttonLabel,
        ], new Response('', $hasErrors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** @return array{message: string, formatId: int|null, rowHtml: string} */
    private function formatSavedPayload(ChapeletCodeFormat $format, string $action): array
    {
        return [
            'message' => sprintf('Le format %s a été %s.', $format->getNom(), $action === 'created' ? 'ajouté' : 'mis à jour'),
            'formatId' => $format->getId(),
            'rowHtml' => $this->renderView('chapelet_code_format/_row.html.twig', ['format' => $format, 'deletion_reason' => $this->formats->deletionReason($format)]),
        ];
    }
}
