<?php

namespace App\Repository;

use App\Entity\Facture;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Facture>
 */
class FactureRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Facture::class);
    }

    public function findLatestInvoiceForClientSince(User $client, \DateTimeImmutable $since): ?Facture
    {
        return $this->createQueryBuilder('facture')
            ->andWhere('facture.client = :client')
            ->andWhere('facture.type = :type')
            ->andWhere('facture.createdAt >= :since')
            ->setParameter('client', $client)
            ->setParameter('type', 'FAC')
            ->setParameter('since', $since)
            ->orderBy('facture.createdAt', 'DESC')
            ->addOrderBy('facture.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return Facture[] */
    public function findForWorkspace(string $search = '', string $document = '', string $payment = '', bool $showPaid = false): array
    {
        $query = $this->createQueryBuilder('facture')
            ->leftJoin('facture.client', 'client')
            ->addSelect('client')
            ->orderBy('facture.createdAt', 'DESC')
            ->addOrderBy('facture.id', 'DESC');

        if ($search !== '') {
            $query->andWhere('LOWER(facture.numeroFacture) LIKE :search OR LOWER(client.nomResponsable) LIKE :search OR LOWER(client.nomSociete) LIKE :search')
                ->setParameter('search', '%'.mb_strtolower($search).'%');
        }

        if ($document === 'invoice') {
            $query->andWhere('facture.type = :invoiceType')->setParameter('invoiceType', 'FAC');
        } elseif ($document === 'credit') {
            $query->andWhere('facture.type = :creditType')->setParameter('creditType', 'AVV');
        }

        if ($payment === 'paid') {
            $query->andWhere('facture.statutPaiement = :paidStatus')->setParameter('paidStatus', 'Payé');
        } elseif ($payment === 'pending') {
            $query->andWhere('(facture.type = :creditType OR facture.statutPaiement <> :paidStatus)')
                ->setParameter('creditType', 'AVV')
                ->setParameter('paidStatus', 'Payé');
        } elseif (!$showPaid) {
            $query->andWhere('(facture.type = :creditType OR facture.statutPaiement <> :paidStatus)')
                ->setParameter('creditType', 'AVV')
                ->setParameter('paidStatus', 'Payé');
        }

        return $query->getQuery()->getResult();
    }

    //    /**
    //     * @return Facture[] Returns an array of Facture objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('f')
    //            ->andWhere('f.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('f.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Facture
    //    {
    //        return $this->createQueryBuilder('f')
    //            ->andWhere('f.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
