<?php

namespace App\Service;

use App\Logging\EmailFailureLogger;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use App\Email\ManagedMailer;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class MonthlyUsageResetService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly ManagedMailer $mailer,
        private readonly EmailFailureLogger $emailFailureLogger,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function reset(): MonthlyUsageResetResult
    {
        $users = $this->userRepository->findAll();

        foreach ($users as $user) {
            // A negative balance represents additional chapelets already bought with bonus.
            foreach ($user->getSimUsages() as $usage) $usage->setUsed(min(0, $usage->getUsed()));
            $user->setSim5Usage(0);
            $user->setSim10Usage(0);
            $user->setSim15Usage(0);
            $user->setSim20Usage(0);
        }

        // The reset is the business action. It must not depend on the mail server.
        $this->entityManager->flush();

        $notificationsSent = 0;
        $notificationsFailed = 0;

        foreach ($users as $user) {
            $stage = 'preparation';
            try {
                $email = (new TemplatedEmail())
                    ->from('service@sym-boost.com')
                    ->to($user->getEmail())
                    ->subject('Réinitialisation de vos usages de cartes SIM')
                    ->htmlTemplate('emails/usages/usage_reset.html.twig')
                    ->context([
                        'user' => $user,
                        'clientDashboardUrl' => $this->urls->generate('app_syma_business', [], UrlGeneratorInterface::ABSOLUTE_URL),
                    ]);

                $stage = 'send';
                $this->mailer->send('usage.reset', $email, ['nom' => $user->getNomResponsable(), 'lien' => $this->urls->generate('app_syma_business', [], UrlGeneratorInterface::ABSOLUTE_URL)]);
                ++$notificationsSent;
            } catch (\Throwable $exception) {
                ++$notificationsFailed;
                $this->emailFailureLogger->logFailure('monthly_usage_reset', $user, 'emails/usages/usage_reset.html.twig', $exception, $stage);
            }
        }

        return new MonthlyUsageResetResult(
            count($users),
            $notificationsSent,
            $notificationsFailed,
        );
    }
}
