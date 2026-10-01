<?php

namespace App\Service;

use App\Entity\SimType;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class SimUsageUpdater
{
	private EntityManagerInterface $entityManager;
	private SimOrderAvailability $availability;

	public function __construct(EntityManagerInterface $entityManager, SimOrderAvailability $availability)
	{
		$this->entityManager = $entityManager;
		$this->availability = $availability;
	}

	/**
	 * Met à jour l'usage du type de SIM pour un utilisateur donné.
	 *
	 * @param User   $user    L'utilisateur à mettre à jour
	 * @param SimType $simType Le type de SIM commandé
	 * @param int    $quantity La quantité à ajouter à l'usage actuel
	 */
	public function updateSimUsage(User $user, SimType $simType, int $quantity): void
	{
		$denomination = $this->availability->getDenomination($simType);

		// Sélectionne le type de SIM à mettre à jour
		switch ($denomination) {
			case 5:
				$user->setSim5Usage((int) $user->getSim5Usage() + $quantity);
				break;
			case 10:
				$user->setSim10Usage((int) $user->getSim10Usage() + $quantity);
				break;
			case 15:
				$user->setSim15Usage((int) $user->getSim15Usage() + $quantity);
				break;
			case 20:
				$user->setSim20Usage((int) $user->getSim20Usage() + $quantity);
				break;
			default:
				throw new \InvalidArgumentException(sprintf(
					'Le type de SIM « %s » ne peut pas être commandé avec le code « %s ».',
					$simType->getNom(),
					$simType->getCode()
				));
		}

		// Le contrôleur effectue un seul flush pour la commande et l'usage.
		$this->entityManager->persist($user);
	}
}
