<?php
namespace App\Service;

use App\Repository\PendingSimCardsRepository;

class SerialNumberComparator
{
	public function __construct(private PendingSimCardsRepository $pendingSimCardsRepository) {}

	public function compareSerialNumbers(): bool
	{
		return $this->pendingSimCardsRepository->hasUnpublishedCards();
	}
}
