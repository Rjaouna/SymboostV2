<?php

namespace App\Service;

use App\Entity\{ChapeletCodeFormat, SimType};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class SimTypeFormatAssignment
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly SimTypeDeletionGuard $usage, private readonly ChapeletCodeFormatValidator $validator) {}

    public function assign(SimType $type, ChapeletCodeFormat $format): void
    {
        if (!$this->manager->getConnection()->isTransactionActive()) throw new \LogicException('La liaison du format doit être transactionnelle.');
        $previous = null;
        if ($type->getId() !== null) {
            $this->manager->lock($type, LockMode::PESSIMISTIC_WRITE);
            $previous = $this->manager->getConnection()->fetchOne('SELECT chapelet_code_format_id FROM sim_type WHERE id = ?', [$type->getId()]);
        }
        $this->manager->refresh($format, LockMode::PESSIMISTIC_READ);
        $unchanged = $previous !== null && (int) $previous === $format->getId();
        if (!$format->isActif() && !$unchanged) throw new \DomainException('Ce format vient d’être désactivé. Sélectionnez un format actif.');
        if (!$unchanged && $type->getId() !== null) {
            if ($previous !== null && $this->usage->reasonFor($type) !== null) throw new \DomainException('Ce type est déjà utilisé. Son opérateur ne peut plus être modifié.');
            $codes = $this->manager->getConnection()->fetchFirstColumn('SELECT code_chapelet FROM chapelet WHERE type_cartes_id = ?', [$type->getId()]);
            foreach ($codes as $code) {
                if (!$this->validator->matches($format, $code)) throw new \DomainException('Les chapelets existants ne correspondent pas à ce format. Choisissez leur opérateur actuel.');
            }
        }
        $type->setChapeletCodeFormat($format);
    }
}
