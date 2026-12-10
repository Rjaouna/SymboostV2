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
    public function __construct(private EntityManagerInterface $manager, private UserRepository $users, private Security $security) {}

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

    public function clientQuery(?string $email): QueryBuilder
    {
        $query = $this->users->createSelectableClientQueryBuilder();
        if ($email !== null) {
            $query->join('u.tournee', 't')->join('t.commercial', 'c')
                ->andWhere('c.email = :commercial')->andWhere('t.completed = false')
                ->andWhere('t.status != :closed OR t.status IS NULL')->andWhere('u.delivered = false OR u.delivered IS NULL')
                ->setParameter('commercial', $email)->setParameter('closed', 'closed');
        }
        return $query;
    }

    public function clients(User $user, string $search, int $page): array
    {
        $query = $this->clientQuery($user->getUserIdentifier());
        $search = mb_substr(trim($search), 0, 100);
        if ($search !== '') {
            $query->andWhere('LOWER(u.nomSociete) LIKE :search OR LOWER(u.nomResponsable) LIKE :search OR LOWER(u.codeClient) LIKE :search')
                ->setParameter('search', '%'.mb_strtolower($search).'%');
        }
        $total = (int) (clone $query)->select('COUNT(u.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / 20));
        $page = max(1, min($pages, $page));
        return ['clients' => $this->clientRows($query->setFirstResult(($page - 1) * 20)->setMaxResults(20)),
            'total' => $total, 'page' => $page, 'pages' => $pages, 'search' => $search];
    }

    private function clientRows(QueryBuilder $query): array
    {
        return $query->select('u.id', 'u.nomSociete AS company', 'u.nomResponsable AS name', 'u.codeClient AS code', 'u.adresse AS address', 't.id AS tourId')
            ->getQuery()->getArrayResult();
    }

    public function sales(User $client, User $commercial): array
    {
        $query = $this->manager->createQueryBuilder()
            ->select('o.id', 'o.numero', 'o.simType AS typeCarte', 'o.qte', 'o.qtevalidee', 'o.status', 'o.total', 'o.createdAt AS date', 'o.fieldGift AS offered', 'o.fieldReferenceCents AS referenceCents')
            ->from(Commande::class, 'o')->where('o.user = :client')
            ->andWhere('o.canalVente = :channel')->andWhere('o.factured = false')
            ->setParameter('client', $client)
            ->setParameter('channel', Commande::CANAL_TERRAIN)->orderBy('o.createdAt', 'DESC');
        $rows = FieldSaleOwnership::apply($query, $commercial)->getQuery()->getArrayResult();
        foreach ($rows as &$row) $row['date'] = $row['date']?->format('d/m/Y H:i');
        return $rows;
    }

    /** Also scope direct QR links and API calls to the commercial's assignments. */
    public function assertClientAccess(User $client): ?Tournee
    {
        if ($this->security->isGranted('ROLE_ADMIN')) return $client->getTournee();
        $user = $this->security->getUser();
        $tour = $client->getTournee();
        if ($user && $client->getType() === 'Revendeur' && $tour && !$tour->isCompleted() && $tour->getStatus() !== 'closed'
            && $tour->getCommercial()?->getEmail() === $user->getUserIdentifier()) return $tour;

        // The gift workflow detaches served clients. Only the seller with a
        // pending receipt may continue the delivery in their still-open zone.
        if ($user instanceof User && $client->getType() === 'Revendeur' && $client->isDelivered() && $tour === null && $client->getCodeZone()) {
            $tour = $this->manager->createQueryBuilder()->select('t')->from(Tournee::class, 't')->join('t.commercial', 'c')
                ->where('t.zone = :zone')->andWhere('c.email = :email')->andWhere('t.status != :closed OR t.status IS NULL')
                ->andWhere('EXISTS (SELECT receipt.id FROM '.Commande::class.' receipt WHERE receipt.user = :client AND (receipt.fieldTour = t OR receipt.fieldTour IS NULL) AND (receipt.fieldSeller = :sellerAccount OR (receipt.fieldSeller IS NULL AND receipt.soldBy = :seller AND NOT EXISTS (SELECT namesake.id FROM '.User::class.' namesake WHERE namesake.nomResponsable = :seller AND namesake.id != :sellerAccount))) AND receipt.canalVente = :channel AND receipt.factured = false)')
                ->setParameter('zone', $client->getCodeZone())->setParameter('email', $user->getUserIdentifier())->setParameter('closed', 'closed')
                ->setParameter('client', $client)->setParameter('seller', $user->getNomResponsable())->setParameter('sellerAccount', $user)->setParameter('channel', Commande::CANAL_TERRAIN)
                ->orderBy('t.id', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
            if ($tour) return $tour;
        }
        throw new AccessDeniedException('Ce client ne fait pas partie de vos tournées.');
    }
}
