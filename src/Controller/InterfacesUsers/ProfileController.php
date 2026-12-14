<?php
// src/Controller/ProfileController.php

namespace App\Controller\InterfacesUsers;

use App\Entity\User;
use App\Form\ProfileType;
use App\Form\ProfilePasswordFormType;
use App\Security\PasswordPolicy;
use App\Service\GeocodingService;
use App\Service\ShippingAddressBook;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Form\FormInterface;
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
		/** @var User $user */
		$user = $this->getUser();
		return $this->renderProfile($user, $this->createProfilePasswordForm());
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
			return $this->renderProfile($user, $form, new Response('', Response::HTTP_UNPROCESSABLE_ENTITY));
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
		GeocodingService $geocodingService,
        ShippingAddressBook $addresses,
	): Response
	{
		if ($this->isGranted('ROLE_COMMERCIAL') && !$this->isGranted('ROLE_ADMIN')) {
			$this->addFlash('info', 'Les informations du profil commercial sont gérées par l’administrateur. Vous pouvez modifier votre mot de passe depuis cet espace.');
			return $this->redirectToRoute('app_profile');
		}

		/** @var User $user */
		$user = $this->getUser();
		$previousAddress = $geocodingService->buildAddress($user);

		// Créer le formulaire pour éditer l'utilisateur
		$companyLocked = $user->getType() === 'Revendeur' && !$this->isGranted('ROLE_ADMIN');
        $delivery = $companyLocked ? $addresses->primary($user) : null;
        $return = $request->query->get('returnTo');
        if (!is_string($return) || strlen($return) > 5000 || str_starts_with($return, '//') || parse_url($return, PHP_URL_PATH) !== '/user/commande/new' || parse_url($return, PHP_URL_HOST) !== null || parse_url($return, PHP_URL_SCHEME) !== null) $return = null;
		$form = $this->createForm(ProfileType::class, $user, ['company_locked' => $companyLocked, 'delivery_address' => $delivery?->text() ?? '', 'action' => $this->generateUrl('app_profile_edit', $return ? ['returnTo' => $return] : [])]);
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

            if ($companyLocked && (string) $form->get('deliveryAddress')->getData() !== ($delivery?->text() ?? '')) {
                $delivery = $addresses->savePrimary($user, (string) $form->get('deliveryAddress')->getData());
            }
			$entityManager->flush();
            $this->addFlash('success', 'Vos coordonnées ont été enregistrées.');
            if ($return) {
                parse_str(parse_url($return, PHP_URL_QUERY) ?? '', $parameters);
                $parameters['shippingAddress'] = $delivery ? (string) $delivery->getId() : 'account';
                $parameters['step'] = 1;
                return $this->redirect('/user/commande/new?'.http_build_query($parameters), 303);
            }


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
			'require_strong_password' => PasswordPolicy::requiresStrength($this->getUser()),
		]);
	}

	private function renderProfile(User $user, FormInterface $form, ?Response $response = null): Response
	{
		$template = $this->isGranted('ROLE_COMMERCIAL') && !$this->isGranted('ROLE_ADMIN')
			? 'interfaces_users/profile/commercial.html.twig'
			: 'interfaces_users/profile/index.html.twig';

		return $this->render($template, [
			'user' => $user,
			'password_form' => $form->createView(),
		], $response);
	}
}
