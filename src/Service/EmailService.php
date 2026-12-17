<?php
// src/Service/EmailService.php
namespace App\Service;

use App\Entity\User;
use App\Logging\EmailFailureLogger;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use App\Email\ManagedMailer;
use Symfony\Component\Mime\Email;
use Twig\Environment;

class EmailService
{
	public function __construct(
		private ManagedMailer $mailer,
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
			$assigned = isset($context['quota']);
            $values = ['nom' => $user->getNomResponsable() ?? '', 'lien' => $context['clientDashboardUrl'] ?? '', 'date' => ($context['lastUpdatedQuotaAt'] ?? $context['updateDate'] ?? new \DateTimeImmutable())->format('d/m/Y')];
            if ($assigned) $values['quota'] = $context['quota'];
            else { $values['ancien_quota'] = (string) ($context['oldQuota'] ?? ''); $values['nouveau_quota'] = (string) ($context['newQuota'] ?? ''); }
            $this->mailer->send($assigned ? 'quota.assigned' : 'quota.changed', $email, $values);
		} catch (\Throwable $exception) {
			$this->emailFailureLogger->logFailure('quota_change', $user, $template, $exception);
			if (!$exception instanceof TransportExceptionInterface) {
				throw $exception;
			}
		}
	}
}
