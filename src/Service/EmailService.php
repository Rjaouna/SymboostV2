<?php
// src/Service/EmailService.php
namespace App\Service;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

class EmailService
{
	public function __construct(
		private MailerInterface $mailer,
		private Environment $twig,
		private LoggerInterface $logger,
	) {}

	public function sendQuotaChangeEmail(User $user, string $template, array $context): void
	{
		$message = $this->twig->render($template, $context);

		$email = (new Email())
			->from('service@sym-boost.com')
			->to($user->getEmail())
			->subject('Sym boost - Quota info !')
			->html($message);

		try {
			$this->mailer->send($email);
		} catch (TransportExceptionInterface $exception) {
			$this->logger->warning('La notification de quota n\'a pas pu être envoyée.', [
				'user_id' => $user->getId(),
				'exception' => $exception,
			]);
		}
	}
}
