<?php

namespace App\Controller;

use App\Entity\SimType;
use App\Form\SimTypeType;
use App\Repository\SimTypeRepository;
use App\Service\SimTypeVisuals;
use App\Service\SimTypeDeletionGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Psr\Log\LoggerInterface;

#[IsGranted('ROLE_ADMIN')]
#[Route('/sim/type')]
final class SimTypeController extends AbstractController
{
    public function __construct(
        private readonly SimTypeVisuals $visuals,
        private readonly SimTypeDeletionGuard $deletionGuard,
        private readonly \App\Service\SimTypeFormatAssignment $formats,
        private readonly LoggerInterface $logger,
    ) {}

    #[Route(name: 'app_sim_type_index', methods: ['GET'])]
    public function index(SimTypeRepository $simTypeRepository): Response
    {
        $types = $simTypeRepository->findCatalogWithQuotas();
        return $this->render('sim_type/index.html.twig', [
            'sim_types' => $types,
            'deletion_reasons' => $this->deletionGuard->reasonsFor($types),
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
            'deletion_reason' => $this->deletionGuard->reasonFor($simType),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_sim_type_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SimType $simType, EntityManagerInterface $entityManager): Response
    {
        $reason = $this->deletionGuard->reasonFor($simType);
        $form = $this->createForm(SimTypeType::class, $simType, ['bundle_size_locked' => $reason !== null, 'bundle_format_locked' => $reason !== null && $simType->getChapeletCodeFormat() !== null]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->save($form, $simType, $entityManager)) {
            return $this->redirectToRoute('app_sim_type_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('sim_type/edit.html.twig', [
            'sim_type' => $simType,
            'form' => $form,
            'deletion_reason' => $this->deletionGuard->reasonFor($simType),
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
            $message = $entityManager->wrapInTransaction(function () use ($entityManager, $simType): ?string {
                $entityManager->lock($simType, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                if ($reason = $this->deletionGuard->reasonFor($simType)) return $reason;
                $emptyUsages = $entityManager->createQuery('SELECT u FROM App\Entity\UserSimUsage u WHERE u.simType = :type AND u.used = 0 AND u.bonusChapelets = 0 AND u.bonusTtcCents = 0')
                    ->setParameter('type', $simType)->getResult();
                foreach ($emptyUsages as $usage) $entityManager->remove($usage);
                $entityManager->remove($simType);
                return null;
            });
        } catch (\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException) {
            // A reference may have been added after the page was displayed or during deletion.
            $message = 'Impossible de supprimer ce type : il est rattaché au stock ou à un historique.';
        }
        if ($message !== null) {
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
        // Only transfer these values after form validation; invalid ranges must
        // produce field errors, rather than throwing from the entity setter.
        $type->setPrix(str_replace(',', '.', trim((string) $type->getPrix())));
        if (!$form->get('cardsPerBundle')->isDisabled()) $type->setCardsPerBundle($form->get('cardsPerBundle')->getData());
        $previous = $type->getImageFilename();
        $uploaded = null;
        if ($file = $form->get('imageFile')->getData()) {
            try { $uploaded = $this->visuals->upload($file); }
            catch (FileException $error) {
                $this->logger->warning('SIM type image upload failed.', ['exception' => $error]);
                $form->get('imageFile')->addError(new FormError('L’image n’a pas pu être enregistrée. Vérifiez le fichier et réessayez.'));
                return false;
            }
            $type->setImageFilename($uploaded);
        } elseif ($form->get('removeImage')->getData()) { $type->setImageFilename(null); }
        try {
            $error = $manager->wrapInTransaction(function () use ($form, $type, $manager): ?array {
                if ($type->getId() === null) {
                    $lastPosition = $manager->createQueryBuilder()->select('MAX(t.displayPosition)')
                        ->from(SimType::class, 't')->getQuery()->getSingleScalarResult();
                    $type->setDisplayPosition((int) $lastPosition + 1);
                }
                if ($type->getId() !== null) $manager->lock($type, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                $originalSize = $manager->getUnitOfWork()->getOriginalEntityData($type)['cardsPerBundle'] ?? $type->getCardsPerBundle();
                if ($originalSize !== $type->getCardsPerBundle() && $this->deletionGuard->reasonFor($type) !== null) {
                    // A stock/order may have been added since the form was loaded.
                    // Refresh discards all pending edits before wrapInTransaction flushes.
                    $manager->refresh($type, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                    return ['cardsPerBundle', 'Ce type est maintenant utilisé. Son conditionnement ne peut plus être modifié.'];
                }
                try { $this->formats->assign($type, $form->get('operator')->getData()); }
                catch (\DomainException $error) {
                    if ($type->getId() !== null) $manager->refresh($type);
                    return ['operator', $error->getMessage()];
                }
                if (!$type->isGiftOnly()) {
                    foreach ($form as $field) {
                        if ($quota = $field->getConfig()->getAttribute('quota_profile')) $type->setQuotaLimit($quota, $field->getData());
                    }
                }
                $manager->persist($type);
                return null;
            });
        } catch (\Throwable $error) {
            $this->visuals->remove($uploaded);
            throw $error;
        }
        if ($error !== null) {
            $this->visuals->remove($uploaded);
            $form->get($error[0])->addError(new FormError($error[1]));
            return false;
        }
        if ($previous !== $type->getImageFilename()) { $this->visuals->remove($previous); }
        return true;
    }
}
