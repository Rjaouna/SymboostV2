<?php
// src/Controller/ProfileController.php

namespace App\Controller\InterfacesUsers;

use App\Entity\User;
use App\Form\ProfileType;
use App\Form\ProfilePasswordFormType;
use App\Service\GeocodingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;


#[IsGranted('ROLE_USER')]
#[Route('/client')]
class ProfileController extends AbstractController
{
	#[Route('/profile', name: 'app_profile')]
	public function index(): Response
	{
		return $this->render('interfaces_users/profile/index.html.twig', [
			'user' => $this->getUser(), // Récupérer l'utilisateur connecté
			'password_form' => $this->createProfilePasswordForm()->createView(),
		]);
	}

	#[Route('/profile/password', name: 'app_profile_change_password', methods: ['POST'])]
	public function changePassword(
		Request $request,
		EntityManagerInterface $entityManager,
		UserPasswordHasherInterface $passwordHasher,
	): Response
	{
		/** @var User $user */
		$user = $this->getUser();
		$form = $this->createProfilePasswordForm();
		$form->handleRequest($request);

		if (!$form->isSubmitted() || !$form->isValid()) {
			return $this->render('interfaces_users/profile/index.html.twig', [
				'user' => $user,
				'password_form' => $form->createView(),
			], new Response('', Response::HTTP_UNPROCESSABLE_ENTITY));
		}

		/** @var string $plainPassword */
		$plainPassword = $form->get('plainPassword')->getData();
        $user
            ->setPassword($passwordHasher->hashPassword($user, $plainPassword))
            ->setMustChangePassword(false);
		$entityManager->flush();

		$this->addFlash('success', 'Votre mot de passe a été mis à jour.');

		return $this->redirectToRoute('app_profile');
	}

	#[Route('/profile/edit', name: 'app_profile_edit')]
	public function edit(
		Request $request,
		EntityManagerInterface $entityManager,
		GeocodingService $geocodingService
	): Response
	{
		/** @var User $user */
		$user = $this->getUser();
		$previousAddress = $geocodingService->buildAddress($user);

		// Créer le formulaire pour éditer l'utilisateur
		$companyLocked = $user->getType() === 'Revendeur' && !$this->isGranted('ROLE_ADMIN');
		$form = $this->createForm(ProfileType::class, $user, ['company_locked' => $companyLocked]);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$addressChanged = $previousAddress !== $geocodingService->buildAddress($user);

			if ($addressChanged) {
				$user->setLatitude(null);
				$user->setLongitude(null);
			}

			if (!$companyLocked && ($addressChanged || $user->getLatitude() === null || $user->getLongitude() === null)) {
				$geocodingService->updateCoordinates($user);
			}

			$entityManager->flush();


			// Rediriger vers le profil après l'édition
			return $this->redirectToRoute('app_profile');
		}

		return $this->render('interfaces_users/profile/edit.html.twig', [
			'form' => $form->createView(),
			'company_locked' => $companyLocked,
		], new Response(status: $form->isSubmitted() ? 422 : 200));
	}

	private function createProfilePasswordForm()
	{
		return $this->createForm(ProfilePasswordFormType::class, null, [
			'action' => $this->generateUrl('app_profile_change_password'),
			'method' => 'POST',
			'csrf_token_id' => 'profile-password-change',
		]);
	}
}
