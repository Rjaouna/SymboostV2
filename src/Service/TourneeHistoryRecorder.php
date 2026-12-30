<?php

namespace App\Service;

use App\Entity\Tournee;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class TourneeHistoryRecorder
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    /** @param iterable<User> $clients */
    public function recordAssignments(Tournee $tournee, iterable $clients): void
    {
        foreach ($clients as $client) {
            $this->recordClient($tournee, $client, false, null);
        }
    }

    public function recordVisit(Tournee $tournee, User $client, \DateTimeImmutable $visitedAt, ?string $reason = null, ?string $comment = null): void
    {
        $tourId = $tournee->getId();
        $clientId = $client->getId();
        if ($tourId === null || $clientId === null) {
            throw new \LogicException('Une tournée et un revendeur persistés sont nécessaires pour enregistrer l’historique.');
        }

        $connection = $this->manager->getConnection();
        $exists = $connection->fetchOne(
            'SELECT id FROM tournee_client_history WHERE tournee_id = ? AND client_id = ?',
            [$tourId, $clientId],
        );

        if ($exists === false) {
            $this->recordClient($tournee, $client, true, $visitedAt);
            if ($reason !== null) $connection->update('tournee_client_history', ['visit_reason' => $reason, 'visit_comment' => $comment], ['tournee_id' => $tourId, 'client_id' => $clientId]);
            return;
        }

        $connection->update('tournee_client_history', [
            'visited' => 1,
            'visited_at' => $visitedAt->format('Y-m-d H:i:s'),
            'visit_reason' => $reason,
            'visit_comment' => $comment,
        ], ['tournee_id' => $tourId, 'client_id' => $clientId]);
    }

    private function recordClient(Tournee $tournee, User $client, bool $visited, ?\DateTimeImmutable $visitedAt): void
    {
        $tourId = $tournee->getId();
        $clientId = $client->getId();
        if ($tourId === null || $clientId === null) {
            throw new \LogicException('Une tournée et un revendeur persistés sont nécessaires pour enregistrer l’historique.');
        }

        $now = new \DateTimeImmutable();
        $this->manager->getConnection()->insert('tournee_client_history', [
            'tournee_id' => $tourId,
            'client_id' => $clientId,
            'client_name' => $client->getNomResponsable() ?? 'Revendeur',
            'company_name' => $client->getNomSociete(),
            'client_code' => $client->getCodeClient(),
            'city' => $client->getVille(),
            'visited' => $visited ? 1 : 0,
            'visited_at' => $visitedAt?->format('Y-m-d H:i:s'),
            'recorded_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }
}
