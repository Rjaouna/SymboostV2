<?php

namespace App\Repository;

use App\Entity\RegistrationRequest;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<RegistrationRequest> */
final class RegistrationRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RegistrationRequest::class);
    }

    public function findUsableByToken(string $rawToken): ?RegistrationRequest
    {
        $request = $this->findOneBy(['tokenHash' => hash('sha256', $rawToken)]);

        return $request?->isUsable() ? $request : null;
    }

    public function findLatestOpenForEmail(string $email): ?RegistrationRequest
    {
        return $this->createQueryBuilder('registration')
            ->andWhere('registration.email = :email')
            ->andWhere('registration.status NOT IN (:closedStatuses)')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->setParameter('closedStatuses', [
                RegistrationRequest::STATUS_COMPLETED,
                RegistrationRequest::STATUS_SUPERSEDED,
            ])
            ->orderBy('registration.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return RegistrationRequest[] */
    public function findOpenRegistrations(): array
    {
        return $this->createQueryBuilder('registration')
            ->andWhere('registration.status NOT IN (:closedStatuses)')
            ->setParameter('closedStatuses', [
                RegistrationRequest::STATUS_COMPLETED,
                RegistrationRequest::STATUS_SUPERSEDED,
            ])
            ->orderBy('registration.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

}
