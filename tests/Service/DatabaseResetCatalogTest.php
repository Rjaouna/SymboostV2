<?php

namespace App\Tests\Service;

use App\Service\DatabaseResetCatalog;
use PHPUnit\Framework\TestCase;

final class DatabaseResetCatalogTest extends TestCase
{
    public function testDependenciesAreDirectional(): void
    {
        self::assertContains('order_lines', DatabaseResetCatalog::expand(['orders']));
        self::assertContains('requested_items', DatabaseResetCatalog::expand(['orders']));
        self::assertNotContains('orders', DatabaseResetCatalog::expand(['order_lines']));
        self::assertContains('invoice_lines', DatabaseResetCatalog::expand(['invoices']));
        self::assertNotContains('invoices', DatabaseResetCatalog::expand(['invoice_lines']));
    }

    public function testDefaultsPreserveUnselectedConfiguration(): void
    {
        $expanded = DatabaseResetCatalog::expand(DatabaseResetCatalog::defaults());
        foreach (['code_formats', 'banners', 'company', 'sequences'] as $key) {
            self::assertNotContains($key, $expanded);
        }
        self::assertSame([], array_diff($expanded, array_keys(DatabaseResetCatalog::entries())));
    }

    public function testUnknownSelectionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DatabaseResetCatalog::expand(['unknown']);
    }
}
