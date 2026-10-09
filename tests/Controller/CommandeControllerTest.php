<?php

namespace App\Tests\Controller;

use App\Controller\CommandeController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class CommandeControllerTest extends TestCase
{
    public function testItReadsOnlySupportedOrderFilters(): void
    {
        $filters = $this->readFilters([
            'search' => '  CDE_000042  ',
            'status' => 'validee',
            'zone' => '12',
            'canal' => 'client',
            'billed' => 'no',
            'commercial' => '  Samira  ',
            'date_from' => '2026-10-01',
            'date_to' => '2026-10-08',
        ]);

        self::assertSame('CDE_000042', $filters['search']);
        self::assertSame('validee', $filters['status']);
        self::assertSame(12, $filters['zone']);
        self::assertSame('client', $filters['canal']);
        self::assertSame('no', $filters['billed']);
        self::assertSame('Samira', $filters['commercial']);
        self::assertSame('2026-10-01', $filters['dateFrom']?->format('Y-m-d'));
        self::assertSame('2026-10-08', $filters['dateTo']?->format('Y-m-d'));
    }

    public function testItIgnoresUnsupportedAndInvalidFilters(): void
    {
        $filters = $this->readFilters([
            'status' => 'supprimee',
            'canal' => 'inconnu',
            'billed' => 'pending',
            'date_from' => '2026-99-99',
            'date_to' => 'not-a-date',
        ]);

        self::assertNull($filters['status']);
        self::assertNull($filters['canal']);
        self::assertNull($filters['billed']);
        self::assertNull($filters['dateFrom']);
        self::assertNull($filters['dateTo']);
    }

    public function testItBuildsAFirstPageThenFiveOrderBatches(): void
    {
        $method = new \ReflectionMethod(CommandeController::class, 'buildPagination');
        $method->setAccessible(true);
        $controller = new CommandeController();

        $firstPage = $method->invoke($controller, 33, 1);
        self::assertSame(['page' => 1, 'limit' => 20, 'offset' => 0, 'total' => 33, 'loaded' => 20, 'has_more' => true, 'next_page' => 2], $firstPage);

        $secondPage = $method->invoke($controller, 33, 2);
        self::assertSame(['page' => 2, 'limit' => 5, 'offset' => 20, 'total' => 33, 'loaded' => 25, 'has_more' => true, 'next_page' => 3], $secondPage);

        $lastPage = $method->invoke($controller, 33, 4);
        self::assertSame(['page' => 4, 'limit' => 5, 'offset' => 30, 'total' => 33, 'loaded' => 33, 'has_more' => false, 'next_page' => null], $lastPage);

        $outOfRangePage = $method->invoke($controller, 33, 99);
        self::assertSame($lastPage, $outOfRangePage);
    }

    /** @return array<string, mixed> */
    private function readFilters(array $query): array
    {
        $method = new \ReflectionMethod(CommandeController::class, 'readFilters');
        $method->setAccessible(true);

        return $method->invoke(new CommandeController(), Request::create('/commande', 'GET', $query));
    }
}
