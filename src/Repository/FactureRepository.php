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
    /** Fetch the relationships needed for channel and zone navigation, including credit notes. */
    public function findForChannelWorkspace(): array
    {
        return $this->createQueryBuilder('f')
            ->leftJoin('f.client', 'c')->addSelect('c')
            ->leftJoin('c.codeZone', 'cz')->addSelect('cz')
            ->leftJoin('f.orderLinks', 'l')->addSelect('l')
            ->leftJoin('l.order', 'o')->addSelect('o')
            ->leftJoin('o.fieldTour', 't')->addSelect('t')
            ->leftJoin('t.zone', 'z')->addSelect('z')
            ->leftJoin('f.factureOrigine', 'origin')->addSelect('origin')
            ->leftJoin('origin.client', 'oc')->addSelect('oc')
            ->leftJoin('oc.codeZone', 'ocz')->addSelect('ocz')
            ->leftJoin('origin.orderLinks', 'ol')->addSelect('ol')
            ->leftJoin('ol.order', 'oo')->addSelect('oo')
            ->leftJoin('oo.fieldTour', 'ot')->addSelect('ot')
            ->leftJoin('ot.zone', 'oz')->addSelect('oz')
            ->orderBy('f.createdAt', 'DESC')->addOrderBy('f.id', 'DESC')
            ->getQuery()->getResult();
    }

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
