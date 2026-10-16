<?php

namespace App\Repository;

use App\Entity\SurpriseCampaign;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SurpriseCampaign> */
class SurpriseCampaignRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, SurpriseCampaign::class); }

    /** @return list<SurpriseCampaign> */
    public function findRunning(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('c')->addSelect('sim')->join('c.simType', 'sim')
            ->where('c.status = :live AND c.startsAt <= :now AND c.endsAt > :now AND c.winsCount < c.maxWinners')
            ->setParameter('live', 'live')->setParameter('now', $now)->orderBy('c.endsAt', 'ASC')
            ->getQuery()->getResult();
    }
}
