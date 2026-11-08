<?php

namespace App\Service;

use App\Logging\EmailFailureLogger;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

final class MonthlyUsageResetService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly MailerInterface $mailer,
        private readonly EmailFailureLogger $emailFailureLogger,
    ) {
    }

    public function reset(): MonthlyUsageResetResult
    {
        $users = $this->userRepository->findAll();

        foreach ($users as $user) {
            foreach ($user->getSimUsages() as $usage) $usage->setUsed(0);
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
                        'clientDashboardUrl' => 'https://yourapp.com/client-dashboard',
                    ]);

                $stage = 'send';
                $this->mailer->send($email);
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
