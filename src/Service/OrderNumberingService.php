<?php

namespace App\Service;

use Doctrine\DBAL\Connection;

final class OrderNumberingService
{
    public function __construct(private readonly Connection $connection) {}

    public function nextNumber(): string
    {
        return $this->connection->transactional(function (Connection $connection): string {
            $mysql = $connection->getDatabasePlatform()->getName() === 'mysql';
            $connection->executeStatement($mysql
                ? 'INSERT INTO order_number_sequence (id, counter_value) VALUES (1, 0) ON DUPLICATE KEY UPDATE counter_value = counter_value'
                : 'INSERT INTO order_number_sequence (id, counter_value) VALUES (1, 0) ON CONFLICT(id) DO NOTHING');
            $reserved = (int) $connection->fetchOne('SELECT counter_value FROM order_number_sequence WHERE id = 1'.($mysql ? ' FOR UPDATE' : ''));
            $latest = (int) $connection->fetchOne($mysql
                ? "SELECT COALESCE(MAX(CAST(SUBSTRING(numero, 5) AS UNSIGNED)), 0) FROM commande WHERE numero REGEXP '^CDE_[0-9]+$'"
                : "SELECT COALESCE(MAX(CAST(SUBSTR(numero, 5) AS INTEGER)), 0) FROM commande WHERE numero LIKE 'CDE_%'");
            $next = max($reserved, $latest) + 1;
            if ($next > 9999999999) { throw new \DomainException('La numérotation des commandes a atteint sa limite.'); }
            $connection->executeStatement('UPDATE order_number_sequence SET counter_value = ? WHERE id = 1', [$next]);
            return 'CDE_'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
        });
    }
}
