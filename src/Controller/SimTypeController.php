<?php

namespace App\Controller;

use App\Entity\SimType;
use App\Form\SimTypeType;
use App\Repository\SimTypeRepository;
use App\Service\SimTypeVisuals;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

#[IsGranted('ROLE_ADMIN')]
#[Route('/sim/type')]
final class SimTypeController extends AbstractController
{
    public function __construct(private readonly SimTypeVisuals $visuals) {}

    #[Route(name: 'app_sim_type_index', methods: ['GET'])]
    public function index(SimTypeRepository $simTypeRepository): Response
    {
        return $this->render('sim_type/index.html.twig', [
            'sim_types' => $simTypeRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_sim_type_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $simType = new SimType();
        $form = $this->createForm(SimTypeType::class, $simType);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->save($form, $simType, $entityManager)) {
            return $this->redirectToRoute('app_sim_type_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('sim_type/new.html.twig', [
            'sim_type' => $simType,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}', name: 'app_sim_type_show', methods: ['GET'])]
    public function show(SimType $simType): Response
    {
        return $this->render('sim_type/show.html.twig', [
            'sim_type' => $simType,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_sim_type_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SimType $simType, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SimTypeType::class, $simType);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->save($form, $simType, $entityManager)) {
            return $this->redirectToRoute('app_sim_type_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('sim_type/edit.html.twig', [
            'sim_type' => $simType,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}', name: 'app_sim_type_delete', methods: ['POST'])]
    public function delete(Request $request, SimType $simType, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete'.$simType->getId(), $request->getPayload()->getString('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré.'], Response::HTTP_FORBIDDEN);
            }

            return $this->redirectToRoute('app_sim_type_index', [], Response::HTTP_SEE_OTHER);
        }

        $filename = $simType->getImageFilename();
        try {
            $entityManager->wrapInTransaction(function () use ($entityManager, $simType): void {
                $entityManager->lock($simType, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                $emptyUsages = $entityManager->createQuery('SELECT u FROM App\Entity\UserSimUsage u WHERE u.simType = :type AND u.used = 0 AND u.bonusChapelets = 0 AND u.bonusTtcCents = 0')
                    ->setParameter('type', $simType)->getResult();
                foreach ($emptyUsages as $usage) $entityManager->remove($usage);
                $entityManager->remove($simType);
            });
        } catch (\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException) {
            $message = 'Ce type est utilisé dans le stock ou l’historique. Il ne peut pas être supprimé.';
            if ($request->isXmlHttpRequest()) return $this->json(['success' => false, 'message' => $message], Response::HTTP_CONFLICT);
            $this->addFlash('warning', $message);
            return $this->redirectToRoute('app_sim_type_index', [], Response::HTTP_SEE_OTHER);
        }
        $this->visuals->remove($filename);

        if ($request->isXmlHttpRequest()) {
            return $this->json(['success' => true, 'message' => 'Le type de carte SIM a été supprimé.']);
        }

        return $this->redirectToRoute('app_sim_type_index', [], Response::HTTP_SEE_OTHER);
    }

    private function save(FormInterface $form, SimType $type, EntityManagerInterface $manager): bool
    {
        $previous = $type->getImageFilename();
        $uploaded = null;
        if ($file = $form->get('imageFile')->getData()) {
            try { $uploaded = $this->visuals->upload($file); }
            catch (FileException $error) { $form->get('imageFile')->addError(new FormError($error->getMessage())); return false; }
            $type->setImageFilename($uploaded);
        } elseif ($form->get('removeImage')->getData()) { $type->setImageFilename(null); }
        try {
            $manager->wrapInTransaction(function () use ($form, $type, $manager): void {
                if ($type->getId() !== null) $manager->lock($type, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                if (!$type->isGiftOnly()) {
                    foreach ($form as $field) {
                        if ($quota = $field->getConfig()->getAttribute('quota_profile')) $type->setQuotaLimit($quota, $field->getData());
                    }
                }
                $manager->persist($type);
            });
        } catch (\Throwable $error) {
            $this->visuals->remove($uploaded);
            throw $error;
        }
        if ($previous !== $type->getImageFilename()) { $this->visuals->remove($previous); }
        return true;
    }
}
