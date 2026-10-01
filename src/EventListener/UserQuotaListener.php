<?php

namespace App\EventListener;

use App\Entity\User;
use App\Entity\Quota;
use App\Service\EmailService;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Symfony\Component\Routing\RouterInterface;

class UserQuotaListener
{
	private array $quotaOrder = [
		'first' => 1,
		'second' => 2,
		'third' => 3,
		'fourth' => 4,
	];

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
				'clientDashboardUrl' => $this->router->generate('app_user_Bonus_Controller'),
			];

			$this->emailService->sendQuotaChangeEmail(
				$entity,
				'emails/quotas/quota_assigned.html.twig',
				$context,
			);

			return;
		}

		$template = $this->determineTemplate($oldQuota->getCode(), $newQuota->getCode());
		$context = [
			'user' => $entity,
			'oldQuota' => $oldQuota,
			'newQuota' => $newQuota,
			'updateDate' => new \DateTimeImmutable(),
			'clientDashboardUrl' => $this->router->generate('app_user_Bonus_Controller'),
		];

		$this->emailService->sendQuotaChangeEmail($entity, $template, $context);
	}

	private function determineTemplate(?string $oldCode, ?string $newCode): string
	{
		// Compare the order based on the defined quota order
		$oldOrder = $this->quotaOrder[$oldCode] ?? null;
		$newOrder = $this->quotaOrder[$newCode] ?? null;

		if ($oldOrder === null || $newOrder === null) {
			// Handle the case where an invalid code is given (optional)
			return 'emails/quotas/error_template.html.twig'; // Change as necessary
		}

		return $newOrder > $oldOrder
			? 'emails/quotas/quota_increased.html.twig'
			: 'emails/quotas/quota_reduced.html.twig';
	}
}
