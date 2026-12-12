<?php

namespace App\Repository;

use App\Entity\Tournee;
use App\Entity\Commercial;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Tournee>
 *
 * @method Tournee|null find($id, $lockMode = null, $lockVersion = null)
 * @method Tournee|null findOneBy(array $criteria, array $orderBy = null)
 * @method Tournee[]    findAll()
 * @method Tournee[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class TourneeRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, Tournee::class);
	}

    /** @return Tournee[] */
    public function findOpenTournees(?Commercial $commercial = null): array
    {
        $query = $this->createQueryBuilder('t')
            ->addSelect('commercial', 'zone')
            ->join('t.commercial', 'commercial')
            ->join('t.zone', 'zone')
            ->andWhere('t.status IS NULL OR t.status != :closed')
            ->setParameter('closed', 'closed')
            ->orderBy('t.id', 'DESC');

        if ($commercial !== null) {
            $query->andWhere('t.commercial = :commercial')->setParameter('commercial', $commercial);
        }

        return $query->getQuery()->getResult();
    }

	/**
	 * Retourne toutes les tournées associées à un commercial spécifique.
	 *
	 * @param int $commercialId
	 * @return Tournee[]
	 */
	public function findByCommercial(int $commercialId): array
	{
		return $this->createQueryBuilder('t')
			->andWhere('t.commercial = :commercialId')
			->setParameter('commercialId', $commercialId)
			->orderBy('t.id', 'ASC')
			->getQuery()
			->getResult();
	}

	/**
	 * Retourne toutes les tournées non terminées (incomplètes).
	 *
	 * @return list<array{id: int, zone: string, commercial: string, ownerEmail: string, clients: int|string}>
	 */
	public function findIncompleteTournees(): array
	{
		return $this->createQueryBuilder('t')
			->select('t.id', 'zone.nom AS zone', 'commercial.nom AS commercial', 'commercial.email AS ownerEmail', 'COUNT(clients.id) AS clients')
			->andWhere('t.completed = false')
			->andWhere("t.status IS NULL OR t.status <> 'closed'")
			->join('t.commercial', 'commercial')->join('t.zone', 'zone')->leftJoin('t.clients', 'clients', 'WITH', "clients.type = 'Revendeur'")
			->groupBy('t.id, zone.nom, commercial.nom, commercial.email')
			->orderBy('t.id', 'DESC')
			->getQuery()
			->getArrayResult();
	}

	/**
	 * Retourne toutes les tournées associées à une zone spécifique.
	 *
	 * @param string $zoneCodePostal
	 * @return Tournee[]
	 */
	public function findByZone(string $zoneCodePostal): array
	{
		return $this->createQueryBuilder('t')
			->join('t.zone', 'z')
			->andWhere('z.codePostal = :codePostal')
			->setParameter('codePostal', $zoneCodePostal)
			->orderBy('t.id', 'ASC')
			->getQuery()
			->getResult();
	}
}
