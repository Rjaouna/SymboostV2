<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\DBAL\Connection;

final class CheckoutQuotaReservations
{
    private array $balances = [];
    public function __construct(private readonly Connection $connection) {}
    /** Reservations stay held until Stripe confirms payment or expiration. A local clock alone cannot release a payment in flight. */
    public function forUser(User $user): array
    {
        if ($user->getId() === null) return [];
        return $this->balances[$user->getId()] ??= $this->connection->fetchAllKeyValue("SELECT i.sim_type_id, SUM(i.quantity) FROM order_checkout_item i JOIN order_checkout c ON c.id = i.checkout_id WHERE c.user_id = ? AND c.status = 'pending' GROUP BY i.sim_type_id", [$user->getId()]);
    }
    public function clear(User $user): void { unset($this->balances[$user->getId()]); }
}
