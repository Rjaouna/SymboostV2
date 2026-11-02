<?php
// src/Service/EmailService.php
namespace App\Service;

use App\Entity\User;
use App\Logging\EmailFailureLogger;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

class EmailService
{
	public function __construct(
		private MailerInterface $mailer,
		private Environment $twig,
		private EmailFailureLogger $emailFailureLogger,
	) {}

	public function sendQuotaChangeEmail(User $user, string $template, array $context): void
	{
		try {
			$message = $this->twig->render($template, $context);

			$email = (new Email())
				->from('service@sym-boost.com')
				->to($user->getEmail())
				->subject('Sym boost - Quota info !')
				->html($message);
		} catch (\Throwable $exception) {
			$this->emailFailureLogger->logFailure('quota_change', $user, $template, $exception, 'preparation');
			throw $exception;
		}

		try {
			$this->mailer->send($email);
		} catch (\Throwable $exception) {
			$this->emailFailureLogger->logFailure('quota_change', $user, $template, $exception);
			if (!$exception instanceof TransportExceptionInterface) {
				throw $exception;
			}
		}
	}
}
