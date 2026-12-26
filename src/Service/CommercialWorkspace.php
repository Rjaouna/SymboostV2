<?php

namespace App\Service;

use App\Entity\Tournee;
use App\Entity\Commande;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class CommercialWorkspace
{
    public function __construct(private EntityManagerInterface $manager, private UserRepository $users, private Security $security, private CommercialAccess $access) {}

    public static function emptyDashboard(): array
    {
        return ['active' => 0, 'completed' => 0, 'clients' => 0, 'tours' => [], 'next_clients' => []];
    }

    public function dashboard(User $user): array
    {
        // Counts and bounded projections avoid loading an entire client portfolio.
        $counts = $this->manager->createQueryBuilder()
            ->select('SUM(CASE WHEN t.completed = false AND (t.status != :closed OR t.status IS NULL) THEN 1 ELSE 0 END) AS active', 'SUM(CASE WHEN t.completed = true THEN 1 ELSE 0 END) AS completed')
            ->from(Tournee::class, 't')->join('t.commercial', 'c')
            ->where('c.email = :email')->setParameter('email', $user->getUserIdentifier())->setParameter('closed', 'closed')
            ->getQuery()->getSingleResult();
        $clients = $this->clientQuery($user->getUserIdentifier());
        $clientCount = (int) (clone $clients)->select('COUNT(u.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $tours = $this->manager->createQueryBuilder()
            ->select('t.id', 't.completed', 'z.nom AS zone', 'COUNT(u.id) AS clients')
            ->from(Tournee::class, 't')->join('t.commercial', 'c')->join('t.zone', 'z')->leftJoin('t.clients', 'u')
            ->where('c.email = :email')->andWhere('t.status != :closed OR t.status IS NULL')
            ->setParameter('email', $user->getUserIdentifier())->setParameter('closed', 'closed')
            ->groupBy('t.id', 't.completed', 'z.nom')->orderBy('t.completed', 'ASC')->addOrderBy('t.id', 'DESC')
            ->setMaxResults(3)->getQuery()->getArrayResult();
        return ['active' => (int) $counts['active'], 'completed' => (int) $counts['completed'], 'clients' => $clientCount,
            'tours' => $tours, 'next_clients' => $this->clientRows($clients->setMaxResults(5))];
    }

    public function clientQuery(?string $email, string $scope = 'tour'): QueryBuilder
    {
        $query = $this->users->createSelectableClientQueryBuilder()->leftJoin('u.tournee', 't')->leftJoin('t.commercial', 'c');
        $outside = '(t.id IS NULL OR t.completed = true OR t.status = :closed)';
        if ($scope === 'standalone') return $query->andWhere($outside)->setParameter('closed', 'closed');
        if ($email !== null) {
            $assigned = '(c.email = :commercial AND t.completed = false AND (t.status != :closed OR t.status IS NULL) AND (u.delivered = false OR u.delivered IS NULL))';
            $query->andWhere($scope === 'all' ? '('.$outside.' OR '.$assigned.')' : $assigned)
                ->setParameter('commercial', $email)->setParameter('closed', 'closed');
        }
        return $query;
    }

    public function clients(User $user, string $search, int $page, bool $standalone = false): array
    {
        // Show an assigned client as a tour visit when a search from the
        // standalone screen finds one. Access to another seller's tour stays denied.
        $query = $this->clientQuery($user->getUserIdentifier(), $standalone ? ($this->access->allowed('tournees') ? 'all' : 'standalone') : 'tour');
        $search = mb_substr(trim($search), 0, 100);
        if ($standalone && $search === '') {
            return ['clients' => [], 'standalone' => true, 'total' => 0, 'page' => 1, 'pages' => 1, 'search' => $search];
        }
        if ($search !== '') {
            $query->andWhere('(LOWER(u.nomSociete) LIKE :search OR LOWER(u.nomResponsable) LIKE :search OR LOWER(u.codeClient) LIKE :search OR LOWER(u.telephoneMobile) LIKE :search OR LOWER(u.telephoneFixe) LIKE :search)')
                ->setParameter('search', '%'.mb_strtolower($search).'%');
        }
        $total = (int) (clone $query)->select('COUNT(u.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        if ($standalone) {
            $rows = $this->clientRows($query->setMaxResults(2));
            foreach ($rows as &$row) {
                if ($row['tourCompleted'] || $row['tourStatus'] === 'closed') $row['tourId'] = null;
                unset($row['tourCompleted'], $row['tourStatus']);
            }
            return ['clients' => $rows, 'standalone' => true, 'total' => $total, 'page' => 1, 'pages' => 1, 'search' => $search];
        }
        $pages = max(1, (int) ceil($total / 20));
        $page = max(1, min($pages, $page));
        $rows = $this->clientRows($query->setFirstResult(($page - 1) * 20)->setMaxResults(20));
        return ['clients' => $rows, 'standalone' => $standalone,
            'total' => $total, 'page' => $page, 'pages' => $pages, 'search' => $search];
    }

    private function clientRows(QueryBuilder $query): array
    {
        return $query->select('u.id', 'u.nomSociete AS company', 'u.nomResponsable AS name', 'u.codeClient AS code', 'u.adresse AS address', 'u.latitude AS latitude', 'u.longitude AS longitude', 't.id AS tourId', 't.completed AS tourCompleted', 't.status AS tourStatus')
            ->getQuery()->getArrayResult();
    }

    public function sales(User $client, User $commercial): array
    {
        $query = $this->manager->createQueryBuilder()
            ->select('o.id', 'o.numero', 'o.simType AS typeCarte', 'IDENTITY(o.TypeSim) AS typeId', 'o.qte', 'o.qtevalidee', 'o.status', 'o.total', 'o.createdAt AS date', 'o.fieldGift AS offered', 'o.fieldReferenceCents AS referenceCents', 'o.factured AS factured', 'IDENTITY(o.fieldTour) AS tourId', 'tour.completed AS tourCompleted', 'tour.status AS tourStatus')
            ->addSelect('o.fieldTariff AS tariff')
            ->from(Commande::class, 'o')->leftJoin('o.fieldTour', 'tour')->where('o.user = :client')
            ->andWhere('o.canalVente = :channel')->andWhere('o.factured = false')->andWhere('o.status <> :cancelled')
            ->setParameter('client', $client)
            ->setParameter('channel', Commande::CANAL_TERRAIN)->setParameter('cancelled', 'annulee')->orderBy('o.createdAt', 'DESC');
        $rows = FieldSaleOwnership::apply($query, $commercial)->getQuery()->getArrayResult();
        foreach ($rows as &$row) {
            $row['cancellable'] = $row['status'] === 'validee' && empty($row['factured'])
                && ($row['tourId'] === null || (!$row['tourCompleted'] && $row['tourStatus'] !== 'closed'
                    && (int) $row['tourId'] === $client->getTournee()?->getId()));
            $row['date'] = $row['date']?->format('d/m/Y H:i');
        }
        return $rows;
    }

    /** Outside an active tour, eligible resellers can receive ordinary field sales. */
    public function assertClientAccess(User $client): ?Tournee
    {
        $user = $this->security->getUser();
        $tour = $client->getTournee();
        if ($user instanceof User && $client->getType() === 'Revendeur' && $client->getCodeClient() !== null) {
            if (!$tour || $tour->isCompleted() || $tour->getStatus() === 'closed') { $this->access->require('hors_tournee'); return null; }
            if ($this->security->isGranted('ROLE_ADMIN') || $tour->getCommercial()?->getEmail() === $user->getUserIdentifier()) {
                $this->access->require('tournees'); return $tour;
            }
        }
        throw new AccessDeniedException('Ce client appartient à une autre tournée active ou n’est pas autorisé à commander.');
    }
}
