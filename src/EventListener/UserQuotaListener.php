<?php

namespace App\EventListener;

use App\Entity\User;
use App\Entity\Quota;
use App\Service\EmailService;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Symfony\Component\Routing\RouterInterface;

class UserQuotaListener
{
	public function __construct(
		private EmailService $emailService,
		private RouterInterface $router,
	) {}

	public function preUpdate(PreUpdateEventArgs $args): void
	{
		$entity = $args->getObject();

		if (!$entity instanceof User || $entity->getType() !== 'Revendeur' || !$args->hasChangedField('quotas')) {
			return;
		}

		$oldQuota = $args->getOldValue('quotas');
		$newQuota = $args->getNewValue('quotas');

		if (!$newQuota instanceof Quota) {
			return;
		}

		$entity->setLastUpdatedQuotaAt(new \DateTimeImmutable());
		$entityManager = $args->getObjectManager();
		$entityManager->getUnitOfWork()->recomputeSingleEntityChangeSet(
			$entityManager->getClassMetadata(User::class),
			$entity,
		);

		if (!$oldQuota instanceof Quota) {
			$context = [
				'user' => $entity,
				'quota' => $newQuota->getNom(),
				'lastUpdatedQuotaAt' => $entity->getLastUpdatedQuotaAt(),
				'clientDashboardUrl' => $this->router->generate('app_user_Bonus_Controller', [], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL),
			];

			$this->emailService->sendQuotaChangeEmail(
				$entity,
				'emails/quotas/quota_assigned.html.twig',
				$context,
			);

			return;
		}

		$template = 'emails/quotas/quota_changed.html.twig';
		$context = [
			'user' => $entity,
			'oldQuota' => $oldQuota,
			'newQuota' => $newQuota,
			'updateDate' => new \DateTimeImmutable(),
			'clientDashboardUrl' => $this->router->generate('app_user_Bonus_Controller', [], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL),
		];

		$this->emailService->sendQuotaChangeEmail($entity, $template, $context);
	}

}
