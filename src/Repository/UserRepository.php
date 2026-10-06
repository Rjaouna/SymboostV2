<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }
    public function findAllWithCoordinates(): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.type = :clientType')
            ->andWhere('u.latitude IS NOT NULL')
            ->andWhere('u.longitude IS NOT NULL')
            ->setParameter('clientType', 'Revendeur')
            ->orderBy('u.nomSociete', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return User[]
     */
    public function findClientsMissingCoordinates(): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.type = :clientType')
            ->andWhere('u.adresse IS NOT NULL')
            ->andWhere("TRIM(u.adresse) <> ''")
            ->andWhere('(u.latitude IS NULL OR u.longitude IS NULL)')
            ->setParameter('clientType', 'Revendeur')
            ->orderBy('u.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function createSelectableClientQueryBuilder(): QueryBuilder
    {
        return $this->createResellerQueryBuilder()
            ->andWhere('u.codeClient IS NOT NULL')
            ->andWhere('u.sim5Usage >= 0')
            ->andWhere('u.sim10Usage >= 0')
            ->andWhere('u.sim15Usage >= 0')
            ->andWhere('u.sim20Usage >= 0');
    }

    public function createResellerQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.type = :clientType')
            ->setParameter('clientType', 'Revendeur')
            ->orderBy('u.nomSociete', 'ASC')
            ->addOrderBy('u.nomResponsable', 'ASC');
    }

    public function countPendingResellers(): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.type = :type')
            ->andWhere('u.codeClient IS NULL')
            ->setParameter('type', 'Revendeur')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return User[] */
    public function findRecentlyActiveResellers(\DateTimeImmutable $activeSince, ?int $limit = null): array
    {
        $queryBuilder = $this->createResellerQueryBuilder()
            ->andWhere('u.lastActiveAt >= :activeSince')
            ->setParameter('activeSince', $activeSince)
            ->orderBy('u.lastActiveAt', 'DESC');

        if ($limit !== null) {
            $queryBuilder->setMaxResults($limit);
        }

        return $queryBuilder->getQuery()->getResult();
    }

    public function countRecentlyActiveResellers(\DateTimeImmutable $activeSince): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.type = :type')
            ->andWhere('u.lastActiveAt >= :activeSince')
            ->setParameter('type', 'Revendeur')
            ->setParameter('activeSince', $activeSince)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<array{quota: string|null, count: string}> */
    public function countResellersByQuota(): array
    {
        return $this->createQueryBuilder('u')
            ->select('q.nom AS quota, COUNT(u.id) AS count')
            ->leftJoin('u.quotas', 'q')
            ->andWhere('u.type = :type')
            ->setParameter('type', 'Revendeur')
            ->groupBy('q.id, q.nom')
            ->getQuery()
            ->getArrayResult();
    }
    //    /**
    //     * @return User[] Returns an array of User objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('u')
    //            ->andWhere('u.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('u.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?User
    //    {
    //        return $this->createQueryBuilder('u')
    //            ->andWhere('u.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
