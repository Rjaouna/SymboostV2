<?php

namespace App\Controller;

use App\Entity\RegistrationRequest;
use App\Entity\User;
use App\Exception\CompanyLookupException;
use App\Form\RegistrationDetailsFormType;
use App\Form\RegistrationEmailFormType;
use App\Form\RegistrationSiretFormType;
use App\Repository\QuotaRepository;
use App\Repository\RegistrationRequestRepository;
use App\Repository\UserRepository;
use App\Service\CompanyLookupService;
use App\Service\RegistrationAbuseGuard;
use App\Service\RegistrationHumanChallenge;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use App\Email\ManagedMailer;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class RegistrationController extends AbstractController
{
    private const SESSION_TOKEN = 'registration_token';
    private const SESSION_EMAIL = 'registration_email';
    private const SESSION_COMPLETED_EMAIL = 'registration_completed_email';
    private const SESSION_LAST_SENT_AT = 'registration_email_sent_at';
    private const SESSION_LAST_SENT_EMAIL = 'registration_email_sent_to';
    private const SESSION_FORM_OPENED_AT = 'registration_form_opened_at';
    private const TOKEN_LIFETIME = 'PT24H';
    private const RESEND_COOLDOWN_SECONDS = 60;

    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserRepository $userRepository,
        RegistrationRequestRepository $registrationRepository,
        EntityManagerInterface $entityManager,
        ManagedMailer $mailer,
        LoggerInterface $logger,
        RegistrationAbuseGuard $abuseGuard,
        RegistrationHumanChallenge $humanChallenge,
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_syma_business');
        }

        $session = $request->getSession();
        if (!$session->has(self::SESSION_FORM_OPENED_AT)) {
            $session->set(self::SESSION_FORM_OPENED_AT, time());
        }

        $form = $this->createForm(RegistrationEmailFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $startedAt = (int) $session->get(self::SESSION_FORM_OPENED_AT, 0);

            if (!$abuseGuard->consume($request)) {
                $form->addError(new FormError('Trop de demandes ont été effectuées. Réessayez dans une heure.'));
            } elseif ($startedAt === 0 || time() - $startedAt < 3) {
                $form->addError(new FormError('La vérification a échoué. Attendez quelques instants avant de réessayer.'));
            } elseif (trim((string) $form->get('companyWebsite')->getData()) !== '') {
                $form->addError(new FormError('La vérification a échoué. Réessayez plus tard.'));
            } elseif ($form->isValid() && !$humanChallenge->validate($request, $form->get('humanCheck')->getData())) {
                $form->addError(new FormError('La vérification humaine a échoué. Réessayez.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $email = mb_strtolower(trim((string) $form->get('email')->getData()));
            $request->getSession()->set(self::SESSION_EMAIL, $email);

            if ($userRepository->findOneBy(['email' => $email]) instanceof User) {
                return $this->redirectToRoute('app_register_check_email');
            }

            $lastSentAt = (int) $request->getSession()->get(self::SESSION_LAST_SENT_AT, 0);
            $lastSentEmail = $request->getSession()->get(self::SESSION_LAST_SENT_EMAIL);
            if ($lastSentEmail === $email && $lastSentAt > time() - self::RESEND_COOLDOWN_SECONDS) {
                $this->addFlash('info', 'Un e-mail vient déjà d’être préparé. Patientez une minute avant un nouvel envoi.');

                return $this->redirectToRoute('app_register_check_email');
            }

            if (($previousRequest = $registrationRepository->findLatestOpenForEmail($email)) !== null) {
                $previousRequest->supersede();
            }

            $rawToken = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
            $registration = new RegistrationRequest(
                $email,
                hash('sha256', $rawToken),
                (new \DateTimeImmutable())->add(new \DateInterval(self::TOKEN_LIFETIME)),
            );
            $entityManager->persist($registration);
            $entityManager->flush();

            $registrationUrl = $this->generateUrl(
                'app_register_verify_email',
                ['token' => $rawToken],
                UrlGeneratorInterface::ABSOLUTE_URL,
            );

            $message = (new TemplatedEmail())
                ->from(new Address('service@sym-boost.com', 'SYM Boost Services'))
                ->to($email)
                ->subject('Continuez votre inscription SYM Boost')
                ->htmlTemplate('registration/email_verification.html.twig')
                ->context([
                    'registration_url' => $registrationUrl,
                    'expires_at' => $registration->getExpiresAt(),
                ]);

            try {
                $mailer->send('registration.verify', $message, ['lien' => $registrationUrl, 'expiration' => $registration->getExpiresAt()->format('d/m/Y à H:i')]);
            } catch (TransportExceptionInterface $exception) {
                $registration->supersede();
                $entityManager->flush();
                $logger->error('Impossible d’envoyer l’e-mail de poursuite d’inscription.', [
                    'registration_id' => $registration->getId(),
                    'exception' => $exception,
                ]);
                $form->get('email')->addError(new FormError(
                    'L’e-mail n’a pas pu être envoyé. Vérifiez l’adresse ou réessayez dans quelques instants.',
                ));

                return $this->renderRegistrationForm($form, $humanChallenge, $request);
            }

            $request->getSession()->set(self::SESSION_LAST_SENT_AT, time());
            $request->getSession()->set(self::SESSION_LAST_SENT_EMAIL, $email);

            return $this->redirectToRoute('app_register_check_email');
        }

        return $this->renderRegistrationForm($form, $humanChallenge, $request);
    }

    #[Route('/register/check-email', name: 'app_register_check_email', methods: ['GET'])]
    public function checkEmail(Request $request): Response
    {
        return $this->render('registration/check_email.html.twig', [
            'registration_email' => $request->getSession()->get(self::SESSION_EMAIL),
        ]);
    }

    #[Route(
        '/register/continue/{token}',
        name: 'app_register_verify_email',
        requirements: ['token' => '[A-Za-z0-9_-]{32,128}'],
        methods: ['GET'],
    )]
    public function verifyEmail(
        string $token,
        Request $request,
        RegistrationRequestRepository $registrationRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $registration = $registrationRepository->findUsableByToken($token);

        if (!$registration instanceof RegistrationRequest) {
            return $this->render('registration/invalid_link.html.twig', [], new Response(status: Response::HTTP_GONE));
        }

        // The public e-mail token is consumed here and replaced with a private
        // session token. Reopening or forwarding the original link no longer works.
        $sessionToken = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $registration->verifyEmail(hash('sha256', $sessionToken));
        $entityManager->flush();

        $request->getSession()->set(self::SESSION_TOKEN, $sessionToken);
        $request->getSession()->set(self::SESSION_EMAIL, $registration->getEmail());

        return $this->redirectToRoute('app_register_company');
    }

    #[Route('/register/company', name: 'app_register_company', methods: ['GET', 'POST'])]
    public function company(
        Request $request,
        RegistrationRequestRepository $registrationRepository,
        CompanyLookupService $companyLookup,
        EntityManagerInterface $entityManager,
    ): Response {
        $registration = $this->registrationFromSession($request, $registrationRepository);
        if (!$registration instanceof RegistrationRequest || $registration->getEmailVerifiedAt() === null) {
            $this->addFlash('warning', 'Votre lien d’inscription est absent ou a expiré. Demandez un nouveau lien.');

            return $this->redirectToRoute('app_register');
        }

        $form = $this->createForm(RegistrationSiretFormType::class, null, [
            'siret' => $registration->getSiret(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $siret = preg_replace('/\D+/', '', (string) $form->get('siret')->getData()) ?? '';

            try {
                $companyProfile = $companyLookup->lookupBySiret($siret);
                $registration->attachCompany($companyProfile);
                $entityManager->flush();

                return $this->redirectToRoute('app_register_details');
            } catch (CompanyLookupException $exception) {
                $form->get('siret')->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('registration/company.html.twig', [
            'siretForm' => $form,
            'registration' => $registration,
        ]);
    }

    #[Route('/register/details', name: 'app_register_details', methods: ['GET', 'POST'])]
    public function details(
        Request $request,
        RegistrationRequestRepository $registrationRepository,
        UserRepository $userRepository,
        QuotaRepository $quotaRepository,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
    ): Response {
        $registration = $this->registrationFromSession($request, $registrationRepository);
        $companyProfile = $registration?->getCompanyProfile();

        if (!$registration instanceof RegistrationRequest || $companyProfile === null) {
            $this->addFlash('warning', 'Vérifiez d’abord votre établissement pour poursuivre.');

            return $this->redirectToRoute('app_register_company');
        }

        $form = $this->createForm(RegistrationDetailsFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($userRepository->findOneBy(['email' => $registration->getEmail()]) instanceof User) {
                $request->getSession()->remove(self::SESSION_TOKEN);
                $this->addFlash('warning', 'Un compte existe déjà avec cette adresse e-mail. Utilisez la page de connexion.');

                return $this->redirectToRoute('app_login');
            }

            $user = (new User())
                ->setEmail($registration->getEmail())
                ->setNomResponsable(trim(sprintf(
                    '%s %s',
                    $form->get('firstName')->getData(),
                    $form->get('lastName')->getData(),
                )))
                ->setTelephoneMobile($this->normalizePhone((string) $form->get('telephoneMobile')->getData()))
                ->setTelephoneFixe($this->normalizeNullablePhone($form->get('telephoneFixe')->getData()))
                ->setNomSociete($companyProfile->legalName)
                ->setNumeroSiret($companyProfile->siret)
                ->setSiren($companyProfile->siren)
                ->setFormeJuridique($companyProfile->legalForm)
                ->setCodeApeNaf($companyProfile->activityCode)
                ->setNumeroTvaIntracommunautaire($companyProfile->vatNumber)
                ->setAdresse($companyProfile->address)
                ->setCodePostal($companyProfile->postalCode)
                ->setVille($companyProfile->city)
                ->setPays($companyProfile->country)
                ->setLatitude($companyProfile->latitude)
                ->setLongitude($companyProfile->longitude)
                ->setRoles(['ROLE_USER'])
                ->setType('Revendeur')
                ->setIsCommercial(false)
                ->setVerified(false)
                ->setTotalBonus('10')
                ->setSim5Usage(0)
                ->setSim10Usage(0)
                ->setSim15Usage(0)
                ->setSim20Usage(0)
                ->setLastUpdatedQuotaAt(new \DateTimeImmutable());

            $quota = $quotaRepository->find(1) ?? $quotaRepository->findOneBy([], ['id' => 'ASC']);
            if ($quota !== null) {
                $user->setQuotas($quota);
            }

            $user->setPassword($passwordHasher->hashPassword($user, bin2hex(random_bytes(32))));
            $entityManager->persist($user);
            $registration->complete($user);

            try {
                $entityManager->flush();
            } catch (UniqueConstraintViolationException) {
                $request->getSession()->remove(self::SESSION_TOKEN);
                $this->addFlash('warning', 'Cette demande a déjà été enregistrée. Utilisez la page de connexion.');

                return $this->redirectToRoute('app_login');
            }

            $request->getSession()->remove(self::SESSION_TOKEN);
            $request->getSession()->set(self::SESSION_COMPLETED_EMAIL, $registration->getEmail());

            return $this->redirectToRoute('app_register_complete');
        }

        return $this->render('registration/details.html.twig', [
            'detailsForm' => $form,
            'registration' => $registration,
            'company' => $companyProfile,
        ]);
    }

    #[Route('/register/complete', name: 'app_register_complete', methods: ['GET'])]
    public function complete(Request $request): Response
    {
        return $this->render('registration/complete.html.twig', [
            'registration_email' => $request->getSession()->get(self::SESSION_COMPLETED_EMAIL),
        ]);
    }

    #[Route('/verify/email', name: 'app_verify_email', methods: ['GET'])]
    public function legacyVerifyEmail(): RedirectResponse
    {
        $this->addFlash('info', 'Le parcours d’inscription a évolué. Recommencez la vérification de votre adresse e-mail.');

        return $this->redirectToRoute('app_register');
    }

    private function registrationFromSession(
        Request $request,
        RegistrationRequestRepository $registrationRepository,
    ): ?RegistrationRequest {
        $token = $request->getSession()->get(self::SESSION_TOKEN);
        if (!is_string($token) || $token === '') {
            return null;
        }

        $registration = $registrationRepository->findUsableByToken($token);
        if (!$registration instanceof RegistrationRequest) {
            $request->getSession()->remove(self::SESSION_TOKEN);
        }

        return $registration;
    }

    private function normalizePhone(string $phone): string
    {
        $phone = trim($phone);
        $prefix = str_starts_with($phone, '+') ? '+' : '';
        $digits = preg_replace('/\D+/', '', $phone) ?? $phone;

        return $prefix.$digits;
    }

    private function normalizeNullablePhone(mixed $phone): ?string
    {
        $phone = trim((string) $phone);

        return $phone === '' ? null : $this->normalizePhone($phone);
    }

    private function renderRegistrationForm(
        FormInterface $form,
        RegistrationHumanChallenge $humanChallenge,
        Request $request,
    ): Response
    {
        return $this->render('registration/register.html.twig', [
            'emailForm' => $form,
            'human_challenge' => $humanChallenge->issue($request),
        ]);
    }
}
