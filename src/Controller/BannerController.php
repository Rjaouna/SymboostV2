<?php

namespace App\Controller;

use App\Entity\Banner;
use App\Form\BannerType;
use App\Repository\BannerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormError;


#[IsGranted('ROLE_ADMIN')]
#[Route('/banner')]
final class BannerController extends AbstractController
{
    #[Route(name: 'app_banner_index', methods: ['GET'])]
    public function index(BannerRepository $bannerRepository): Response
    {
        // Récupérer toutes les bannières
        $banners = $bannerRepository->findAll();

        // Retourner la vue avec les bannières et le nombre de bannières
        return $this->render('banner/index.html.twig', [
            'banners' => $banners,
        ]);
    }


    #[Route('/banner/new', name: 'app_banner_new')]
    public function new(Request $request, EntityManagerInterface $entityManager, SluggerInterface $slugger): Response
    {
        $banner = new Banner();
        $form = $this->createForm(BannerType::class, $banner, ['require_image' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->storeImage($form, $banner, $slugger)) {
            $entityManager->persist($banner);
            $entityManager->flush();

            $this->addFlash('success', 'La bannière a été créée.');
            return $this->redirectToRoute('app_banner_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('banner/new.html.twig', [
            'banner' => $banner,
            'form' => $form->createView(),
        ]);
    }



    #[Route('/{id}/edit', name: 'app_banner_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Banner $banner, EntityManagerInterface $entityManager, SluggerInterface $slugger): Response
    {
        $form = $this->createForm(BannerType::class, $banner);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->storeImage($form, $banner, $slugger)) {
            $entityManager->flush();
            $this->addFlash('success', 'La bannière a été mise à jour.');
            return $this->redirectToRoute('app_banner_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('banner/edit.html.twig', [
            'banner' => $banner,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_banner_delete', methods: ['POST'])]
    public function delete(Request $request, Banner $banner, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete' . $banner->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('La confirmation a expiré.');
        }
        $entityManager->remove($banner);
        $entityManager->flush();
        $this->addFlash('success', 'La bannière a été supprimée.');
        return $this->redirectToRoute('app_banner_index', [], Response::HTTP_SEE_OTHER);
    }

    private function storeImage(FormInterface $form, Banner $banner, SluggerInterface $slugger): bool
    {
        $image = $form->get('image')->getData();
        if (!$image) return true;
        $name = $slugger->slug(pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME))
            .'-'.bin2hex(random_bytes(8)).'.'.$image->guessExtension();
        try {
            $image->move($this->getParameter('banners_directory'), $name);
        } catch (FileException) {
            $form->get('image')->addError(new FormError('L’image n’a pas pu être enregistrée. Réessayez avec votre fichier.'));
            return false;
        }
        $banner->setImage($name);
        return true;
    }
}
