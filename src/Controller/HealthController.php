<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    #[Route('/_health', name: 'app_health', methods: ['GET'])]
    public function __invoke(Connection $connection): Response
    {
        $connection->executeQuery('SELECT 1')->fetchOne();

        return new Response('', Response::HTTP_NO_CONTENT, ['Cache-Control' => 'no-store']);
    }
}
