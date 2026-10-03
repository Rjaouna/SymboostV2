<?php

namespace App\Service;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

final class MonthlyUsageResetService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function reset(): MonthlyUsageResetResult
    {
        $users = $this->userRepository->findAll();

        foreach ($users as $user) {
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

                $this->mailer->send($email);
                ++$notificationsSent;
            } catch (\Throwable $exception) {
                ++$notificationsFailed;
                $this->logger->warning('Monthly usage reset notification could not be sent.', [
                    'user_id' => $user->getId(),
                    'email' => $user->getEmail(),
                    'exception' => $exception,
                ]);
            }
        }

        return new MonthlyUsageResetResult(
            count($users),
            $notificationsSent,
            $notificationsFailed,
        );
    }
}
