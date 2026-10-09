<?php

namespace App\Tests\Controller;

use App\Controller\CarteSimController;
use App\Service\SerialNumberComparator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class CarteSimControllerTest extends TestCase
{
    public function testItAcceptsOnlySupportedStockAvailabilityFilters(): void
    {
        $controller = new CarteSimController($this->createMock(SerialNumberComparator::class));
        $method = new \ReflectionMethod($controller, 'readAvailability');
        $method->setAccessible(true);

        self::assertSame('available', $method->invoke($controller, Request::create('/carte/sim/type/cartesim10', 'GET', ['availability' => 'available'])));
        self::assertSame('reserved', $method->invoke($controller, Request::create('/carte/sim/type/cartesim10', 'GET', ['availability' => 'reserved'])));
        self::assertNull($method->invoke($controller, Request::create('/carte/sim/type/cartesim10', 'GET', ['availability' => 'all'])));
    }
}
