<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class CommercialHomeProgress
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly DistanceCalculator $distanceCalculator,
    ) {}

    /** Open assignments plus visits completed today, including completed tours. */
    public function forUser(User $user, ?\DateTimeImmutable $now = null): array
    {
        // Visits are stored using PHP's default timezone. Bound the business day in Paris.
        $storageTimezone = new \DateTimeZone(date_default_timezone_get());
        $start = ($now ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone('Europe/Paris'))->setTime(0, 0);
        $end = $start->modify('+1 day')->setTimezone($storageTimezone);
        $start = $start->setTimezone($storageTimezone);
        $served = (int) $this->manager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM tournee_client_history h
             INNER JOIN tournee t ON t.id = h.tournee_id
             INNER JOIN commercial c ON c.id = t.commercial_id
             WHERE c.email = ? AND h.visited = 1 AND h.visited_at >= ? AND h.visited_at < ?',
            [$user->getUserIdentifier(), $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')],
        );

        $remaining = $this->manager->createQueryBuilder()
            ->select('u.id', 'u.nomSociete AS company', 'u.nomResponsable AS name', 'u.codeClient AS code', 'u.adresse AS address',
                'u.latitude AS latitude', 'u.longitude AS longitude', 't.id AS tourId')
            ->from(User::class, 'u')->join('u.tournee', 't')->join('t.commercial', 'c')
            ->where('c.email = :email AND u.type = :type AND t.completed = false')
            ->andWhere('(t.status IS NULL OR t.status <> :closed) AND (u.delivered = false OR u.delivered IS NULL)')
            ->setParameter('email', $user->getUserIdentifier())->setParameter('type', 'Revendeur')
            ->setParameter('closed', 'closed')
            ->orderBy('u.id', 'ASC')
            ->getQuery()->getArrayResult();

        $latitude = $user->getLatitude();
        $longitude = $user->getLongitude();
        foreach ($remaining as &$client) {
            $client['distance'] = $latitude !== null && $longitude !== null && $client['latitude'] !== null && $client['longitude'] !== null
                ? $this->distanceCalculator->calculateDistance($latitude, $longitude, $client['latitude'], $client['longitude'])
                : null;
        }
        unset($client);
        // Match the distance ordering used on the tour screen. Unknown distances go last.
        usort($remaining, static fn (array $a, array $b): int => ($a['distance'] ?? INF) <=> ($b['distance'] ?? INF));
        $total = $served + count($remaining);

        return [
            'served' => $served,
            'total' => $total,
            'percent' => $total > 0 ? round(100 * $served / $total, 1) : 0,
            'next' => $remaining[0] ?? null,
        ];
    }
}
