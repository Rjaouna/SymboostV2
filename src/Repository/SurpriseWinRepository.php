<?php

namespace App\Repository;

use App\Entity\SurpriseWin;
use App\Entity\SurpriseCampaign;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SurpriseWin> */
class SurpriseWinRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, SurpriseWin::class); }

    /** @return list<SurpriseWin> */
    public function history(?User $reseller = null, ?SurpriseCampaign $campaign = null, int $limit = 50, int $offset = 0): array
    {
        $query = $this->createQueryBuilder('w')->addSelect('c', 'u', 'o', 'i', 'a')
            ->join('w.campaign', 'c')->join('w.reseller', 'u')->join('w.commande', 'o')
            ->join('w.invoice', 'i')->join('w.creditNote', 'a')->orderBy('w.createdAt', 'DESC')->setMaxResults($limit)->setFirstResult($offset);
        if ($reseller !== null) { $query->andWhere('w.reseller = :user')->setParameter('user', $reseller); }
        if ($campaign !== null) { $query->andWhere('w.campaign = :campaign')->setParameter('campaign', $campaign); }
        return $query->getQuery()->getResult();
    }
}
