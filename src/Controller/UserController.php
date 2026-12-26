<?php

namespace App\Controller;

use App\Entity\Commercial;
use App\Entity\User;
use App\Form\ChangePasswordFormType;
use App\Security\PasswordPolicy;
use App\Form\UserType;
use App\Form\CommercialType;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Email;
use App\Repository\UserRepository;
use App\Repository\CommercialRepository;
use App\Repository\QuotaRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use App\Email\ManagedMailer;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\CodeClientGenerator;
use App\Service\GeocodingService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Form\FormInterface;


#[IsGranted('ROLE_ADMIN')]
#[Route('/app/utilisateurs')]
final class UserController extends AbstractController
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    #[Route(name: 'app_user_index', methods: ['GET'])]
    public function index(UserRepository $userRepository, EntityManagerInterface $entityManager): Response
    {
        // Récupérer les utilisateurs avec un type différent de Commercial et Revendeur
        $users = $entityManager->createQuery(
            'SELECT u
        FROM App\Entity\User u
        WHERE u.type NOT IN (:excludedTypes)'
        )
            ->setParameter('excludedTypes', ['Commercial', 'Revendeur'])
            ->getResult();

        return $this->render('user/index.html.twig', [
            'users' => $users
        ]);
    }

    #[Route('/revendeurs', name: 'app_user_revendeurs', methods: ['GET'])]
    public function revendeurs(UserRepository $userRepository): Response
    {
        // Récupérer les utilisateurs avec un type différent de Commercial et Revendeur
        $users = $userRepository->findBy(['type' => 'Revendeur']);
        $metrics = ['active' => 0, 'quota' => 0, 'on_tour' => 0];
        $quotaCounts = [];
        $pendingPayments = [];
        foreach ($this->entityManager->createQuery(
            'SELECT IDENTITY(c.user) AS userId, COUNT(c.id) AS paymentCount, SUM(c.amountCents) AS totalCents
             FROM App\\Entity\\OrderCheckout c WHERE c.status = :status GROUP BY c.user'
        )->setParameter('status', 'pending')->getArrayResult() as $payment) {
            $pendingPayments[$payment['userId']] = [
                'count' => (int) $payment['paymentCount'],
                'cents' => (int) $payment['totalCents'],
            ];
        }
        foreach ($users as $user) {
            $active = $user->isVerified() && (bool) $user->getCodeClient();
            if ($active) ++$metrics['active'];
            if ($quota = $user->getQuotas()) {
                ++$metrics['quota'];
                $id = $quota->getId();
                if (!isset($quotaCounts[$id])) $quotaCounts[$id] = ['name' => $quota->getNom(), 'count' => 0];
                ++$quotaCounts[$id]['count'];
            }
            if ($user->getTournee() && !$user->getTournee()->isCompleted()) ++$metrics['on_tour'];
        }

        return $this->render('user/revendeurs.html.twig', [
            'users' => $users,
            'metrics' => $metrics,
            'quota_counts' => array_values($quotaCounts),
            'pending_payments' => $pendingPayments,
        ]);
    }

    #[Route('/commeciaux', name: 'app_user_commerciaux', methods: ['GET'])]
    public function commerciaux(
        UserRepository $userRepository,
        CommercialRepository $commercialRepository,
    ): Response
    {
        $users = $userRepository->findBy(['type' => 'Commercial'], ['nomResponsable' => 'ASC']);
        $tourneeMetricsByEmail = $commercialRepository->getTourneeMetricsByEmail();

        $completedTournees = 0;
        $commercialsOnTour = 0;

        foreach ($users as $user) {
            $metrics = $tourneeMetricsByEmail[strtolower(trim((string) $user->getEmail()))] ?? ['completed' => 0, 'active' => 0];
            $completedTournees += $metrics['completed'];
            $commercialsOnTour += $metrics['active'] > 0 ? 1 : 0;
        }

        return $this->render('user/commerciaux.html.twig', [
            'users' => $users,
            'tournee_metrics_by_email' => $tourneeMetricsByEmail,
            'commercials_on_tour' => $commercialsOnTour,
            'completed_tournees' => $completedTournees,
        ]);
    }

    #[Route('/switch-role', name: 'switch_role', methods: ['POST'])]
    public function switchRole(Request $request): JsonResponse
    {
        $role = $request->request->get('role');
        $user = $this->getUser();

        // Check if user is authenticated
        if (!$user) {
            return new JsonResponse(['error' => 'User not authenticated'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        // Check if role is valid
        if (!in_array($role, ['ROLE_USER', 'ROLE_ADMIN'], true)) {
            return new JsonResponse(['error' => 'Invalid role'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Check if user has permission to switch to this role
        if (!in_array($role, $user->getRoles(), true)) {
            return new JsonResponse(['error' => 'Unauthorized role switch'], JsonResponse::HTTP_FORBIDDEN);
        }

        // Update user's active role
        $user->setActiveRole($role);
        $this->entityManager->flush();

        return new JsonResponse(['message' => 'Role switched successfully']);
    }



    #[Route('/new', name: 'app_user_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        GeocodingService $geocodingService
    ): Response
    {
        $user = new User();
        $form = $this->createForm(UserType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($user->getType() === 'Revendeur') {
                $geocodingService->updateCoordinates($user);
            }

            $entityManager->persist($user);
            $entityManager->flush();

            return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('user/new.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    #[Route('/nouveau/commercial', name: 'app_user_new_commercial', methods: ['GET', 'POST'])]
    public function newcommercial(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        ManagedMailer $mailer,
        QuotaRepository $quota,
        CodeClientGenerator $codeClientGenerator,
        GeocodingService $geocodingService
    ): Response {
        // Créer une nouvelle instance de User
        $user = new User();
        $quota = $quota->find(1);

        // Créer le formulaire CommercialType
        $form = $this->createForm(CommercialType::class, $user);
        $form->handleRequest($request);
        // Initialiser un indicateur pour vérifier si l'utilisateur est commercial
        $isCommercial = false;

        // Vérifier si le formulaire est soumis et valide
        if ($form->isSubmitted() && $form->isValid()) {
            
            // Générer un mot de passe aléatoire
            $plainPassword = $this->generateRandomPassword();

            // Encoder le mot de passe
            $hashedPassword = $passwordHasher->hashPassword(
                $user,
                $plainPassword
            );
            $user->setPassword($hashedPassword);

            // Assigner le rôle "ROLE_COMMERCIAL" à l'utilisateur
            $user->setTotalBonus(10); // Assigner le bonus
            $user->setSim5Usage(0); // Assigner le bonus
            $user->setSim10Usage(0); // Assigner le bonus
            $user->setSim15Usage(0); // Assigner le bonus
            $user->setSim20Usage(0); // Assigner le bonus
            // Générer un code client unique
            $codeClient = $codeClientGenerator->generateUniqueCodeClient();
            $user->setCodeClient($codeClient);

            // Assigner le quota récupéré si disponible
            if ($quota) {
                $user->setQuotas($quota);
            } else {
                // Gérer le cas où le quota avec l'ID 1 n'existe pas
                $this->addFlash('error', 'Le quota demandé n\'existe pas.');
                // Vous pouvez choisir de rediriger ou de continuer selon votre logique
            }

            // Vérifier si l'utilisateur est commercial
            if ($user->isCommercial()) { // Utiliser la méthode de l'entité User
                $isCommercial = true;
                $user->setRoles(['ROLE_COMMERCIAL']);
                $user->setType('Commercial');

                // Créer une instance de Commercial associée
                $commercial = new Commercial();
                $commercial->setNom($user->getNomResponsable());
                $commercial->setEmail($user->getEmail());

                // Persister le Commercial
                $entityManager->persist($commercial);
            } else {
                $user->setRoles(['ROLE_USER']);
                $user->setType('Revendeur');
                $user->setLastUpdatedQuotaAt(new \DateTimeImmutable());
                $geocodingService->updateCoordinates($user);

            }

            // Persister le User
            $entityManager->persist($user);

            // Enregistrer toutes les modifications en base de données
            $entityManager->flush();

            // Envoyer le mot de passe par e-mail
            $this->sendPasswordEmail($mailer, $user, $plainPassword);

            // Ajouter un message flash de succès
            if ($isCommercial) {
                $this->addFlash('success', 'Commercial créé avec succès. Le mot de passe a été envoyé par e-mail.');
                // Rediriger vers une route appropriée pour les commerciaux
                return $this->redirectToRoute('app_user_commerciaux', [], Response::HTTP_SEE_OTHER);
            } else {
                $this->addFlash(
                    'success',
                    'Utilisateur créé avec succès. Le mot de passe a été envoyé par e-mail.'
                );
                // Rediriger vers l'édition de l'utilisateur nouvellement créé en incluant l'ID
                return $this->redirectToRoute('app_user_edit', ['id' => $user->getId()]);
            }
        }
        // Rendre le formulaire dans le template
        return $this->render('commercial/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    // Fonction pour générer un mot de passe aléatoire
    private function generateRandomPassword(int $length = 12): string
    {
        // Génère un mot de passe aléatoire sécurisé
        return bin2hex(random_bytes($length / 2));
    }

    // Fonction pour envoyer l'e-mail avec le mot de passe
    private function sendPasswordEmail(ManagedMailer $mailer, User $user, string $plainPassword): void
    {
        try {
            $email = (new Email())
                ->from('service@sym-boost.com')
                ->to($user->getEmail())
                ->subject('Bienvenue chez Sym Boost')
                ->html($this->renderView('commercial/emails/welcome.html.twig', [
                    'user' => $user,
                'password' => $plainPassword,
            ]));

            $mailer->send('account.welcome', $email, ['nom' => $user->getNomResponsable(), 'email' => $user->getEmail(), 'mot_de_passe' => $plainPassword, 'lien' => $this->generateUrl('app_login', [], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL)]);
        } catch (\Exception $e) {
            // Log l'erreur ou prendre une autre action appropriée
            $this->addFlash('warning', 'Utilisateur créé, mais l\'envoi de l\'e-mail a échoué.');
        }
    }

    #[Route('/{id}', name: 'app_user_show', methods: ['GET'])]
    public function show(Request $request, User $user): Response
    {
        $this->setNavigationSubjectType($request, $user);

        return $this->render('user/show.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/{id}/approve', name: 'app_user_approve', methods: ['POST'])]
    public function approve(
        Request $request,
        User $user,
        CodeClientGenerator $codeClientGenerator,
        ManagedMailer $mailer,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
    ): Response {
        if (!$this->isCsrfTokenValid(
            'approve-user-'.$user->getId(),
            $request->getPayload()->getString('_token'),
        )) {
            if ($this->expectsJson($request)) {
                return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré. Actualisez la page et réessayez.'], Response::HTTP_FORBIDDEN);
            }

            throw $this->createAccessDeniedException('Le jeton de validation a expiré.');
        }

        if ($user->getType() !== 'Revendeur') {
            throw $this->createNotFoundException('Cette validation concerne uniquement les comptes revendeurs.');
        }

        if ($user->isVerified() && $user->getCodeClient() !== null) {
            return $this->accountStatusResponse($request, $user, 'Ce compte est déjà actif.', 'info');
        }

        $temporaryPassword = $this->generateTemporaryPassword();

        $user
            ->setCodeClient($user->getCodeClient() ?? $codeClientGenerator->generateUniqueCodeClient())
            ->setPassword($passwordHasher->hashPassword($user, $temporaryPassword))
            ->setVerified(true)
            ->setMustChangePassword(true);
        $entityManager->flush();

        try {
            $message = (new TemplatedEmail())
                ->from(new Address('service@sym-boost.com', 'SYM Boost Services'))
                ->to((string) $user->getEmail())
                ->subject('Votre compte SYM Boost est activé')
                ->htmlTemplate('registration/account_approved_credentials_email.html.twig')
                ->context([
                    'user' => $user,
                    'temporaryPassword' => $temporaryPassword,
                ]);

            $mailer->send('account.approved', $message, ['nom' => $user->getNomResponsable(), 'email' => $user->getEmail(), 'mot_de_passe' => $temporaryPassword, 'lien' => $this->generateUrl('app_login', [], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL)]);
        } catch (TransportExceptionInterface $exception) {
            return $this->accountStatusResponse(
                $request,
                $user,
                'Le compte est validé, mais l’e-mail contenant le mot de passe temporaire n’a pas pu être envoyé. Utilisez la réinitialisation de mot de passe depuis le compte administrateur.',
                'warning',
            );
        }

        return $this->accountStatusResponse(
            $request,
            $user,
            sprintf('Le compte de %s est activé. Ses identifiants temporaires ont été envoyés par e-mail.', $user->getNomResponsable()),
        );
    }

    #[Route('/{id}/deactivate', name: 'app_user_deactivate', methods: ['POST'])]
    public function deactivate(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid(
            'deactivate-user-'.$user->getId(),
            $request->getPayload()->getString('_token'),
        )) {
            if ($this->expectsJson($request)) {
                return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré. Actualisez la page et réessayez.'], Response::HTTP_FORBIDDEN);
            }

            throw $this->createAccessDeniedException('Le jeton de désactivation a expiré.');
        }

        if ($user->getType() !== 'Revendeur') {
            throw $this->createNotFoundException('Cette action concerne uniquement les comptes revendeurs.');
        }

        if (!$user->isVerified()) {
            return $this->accountStatusResponse($request, $user, 'Ce compte est déjà inactif.', 'info');
        }

        $user->setVerified(false);
        $entityManager->flush();

        return $this->accountStatusResponse(
            $request,
            $user,
            sprintf('Le compte de %s est désactivé. Il ne peut plus se connecter.', $user->getNomResponsable()),
        );
    }

    #[Route('/{id}/edit', name: 'app_user_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        User $user,
        EntityManagerInterface $entityManager,
        GeocodingService $geocodingService
    ): Response {
        $this->setNavigationSubjectType($request, $user);
        $previousAddress = $geocodingService->buildAddress($user);
        $form = $this->createForm(UserType::class, $user, [
            'protect_official_company_data' => true,
            'commercial_modules' => $user->getType() === 'Commercial',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($user->getType() === 'Revendeur') {
                $addressChanged = $previousAddress !== $geocodingService->buildAddress($user);

                if ($addressChanged) {
                    $user->setLatitude(null);
                    $user->setLongitude(null);
                }

                if ($addressChanged || $user->getLatitude() === null || $user->getLongitude() === null) {
                    $geocodingService->updateCoordinates($user);
                }
            }

            $entityManager->flush();

            if (in_array('ROLE_COMMERCIAL', $user->getRoles())) {
                return $this->redirectToRoute('app_user_commerciaux', [], Response::HTTP_SEE_OTHER);
            } else if (in_array('ROLE_ADMIN', $user->getRoles())) {
                return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
            }
            return $this->redirectToRoute('app_user_revendeurs', [], Response::HTTP_SEE_OTHER);

        }

        return $this->render('user/edit.html.twig', [
            'user' => $user,
            'form' => $form,
            'password_reset_form' => $this->canResetPassword($user)
                ? $this->createPasswordResetForm($user)
                : null,
            'password_reset_success' => $request->getSession()->getFlashBag()->get('password_reset_success')[0] ?? null,
        ]);
    }

    #[Route('/{id}/reset-password', name: 'app_user_reset_password', methods: ['POST'])]
    public function resetPassword(
        Request $request,
        User $user,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        $this->setNavigationSubjectType($request, $user);

        if (!$this->canResetPassword($user)) {
            throw $this->createAccessDeniedException('Ce type de compte ne peut pas être réinitialisé ici.');
        }

        $passwordResetForm = $this->createPasswordResetForm($user);
        $passwordResetForm->handleRequest($request);

        if ($passwordResetForm->isSubmitted() && $passwordResetForm->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $passwordResetForm->get('plainPassword')->getData();
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
            $entityManager->flush();

            $message = sprintf('Le mot de passe de %s a été réinitialisé.', $user->getNomResponsable());
            if ($request->headers->get('X-SB-Async') !== '1') {
                $this->addFlash('password_reset_success', $message);
                return $this->redirectToRoute('app_user_edit', ['id' => $user->getId(), '_fragment' => 'sb-password-reset'], Response::HTTP_SEE_OTHER);
            }
            return $this->passwordResetResponse($user, $this->createPasswordResetForm($user), $message);
        }

        return $this->passwordResetResponse($user, $passwordResetForm, null, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function passwordResetResponse(User $user, FormInterface $passwordResetForm, ?string $success, int $status = Response::HTTP_OK): Response
    {
        $userForm = $this->createForm(UserType::class, $user, [
            'action' => $this->generateUrl('app_user_edit', ['id' => $user->getId()]),
            'protect_official_company_data' => true,
        ]);

        return $this->render('user/edit.html.twig', [
            'user' => $user,
            'form' => $userForm,
            'password_reset_form' => $passwordResetForm,
            'password_reset_success' => $success,
            'password_reset_error' => $success === null ? 'La réinitialisation n’a pas été effectuée. Vérifiez les champs ci-dessous.' : null,
        ], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/{id}', name: 'app_user_delete', methods: ['POST'])]
    public function delete(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete'.$user->getId(), $request->getPayload()->getString('_token'))) {
            if ($this->expectsJson($request)) {
                return $this->json(['success' => false, 'message' => 'Le jeton de sécurité a expiré.'], Response::HTTP_FORBIDDEN);
            }

            return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
        }

        $entityManager->remove($user);
        $entityManager->flush();

        if ($this->expectsJson($request)) {
            return $this->json(['success' => true, 'message' => 'Le compte a été supprimé.']);
        }

        return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
    }

    private function canResetPassword(User $user): bool
    {
        return in_array($user->getType(), ['Revendeur', 'Commercial'], true);
    }

    private function setNavigationSubjectType(Request $request, User $user): void
    {
        $request->attributes->set('_navigation_subject_type', $user->getType());
    }

    private function expectsJson(Request $request): bool
    {
        return $request->isXmlHttpRequest()
            || str_contains((string) $request->headers->get('Accept'), 'application/json');
    }

    private function accountStatusResponse(Request $request, User $user, string $message, string $level = 'success'): Response
    {
        $active = $user->isVerified() && $user->getCodeClient() !== null;

        if ($this->expectsJson($request)) {
            return $this->json([
                'success' => true,
                'active' => $active,
                'message' => $message,
                'level' => $level,
            ]);
        }

        $this->addFlash($level, $message);

        return $this->redirectToRoute('app_user_show', ['id' => $user->getId()]);
    }

    private function generateTemporaryPassword(): string
    {
        return sprintf('%s-%s-%s',
            strtoupper(bin2hex(random_bytes(3))),
            strtoupper(bin2hex(random_bytes(3))),
            random_int(100, 999),
        );
    }

    private function createPasswordResetForm(User $user): FormInterface
    {
        return $this->createForm(ChangePasswordFormType::class, null, [
            'action' => $this->generateUrl('app_user_reset_password', ['id' => $user->getId()]),
            'method' => 'POST',
            'csrf_token_id' => 'reset-password-'.$user->getId(),
            'require_strong_password' => PasswordPolicy::requiresStrength($user),
        ]);
    }
}
