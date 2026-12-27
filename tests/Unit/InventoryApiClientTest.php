<?php

namespace Tests\Unit;

use App\Services\Inventory\InventoryApiClient;
use App\Services\Inventory\InventoryServiceInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InventoryApiClientTest extends TestCase
{
    public function test_inventory_interface_resolves_to_the_api_client(): void
    {
        $this->assertInstanceOf(InventoryApiClient::class, app(InventoryServiceInterface::class));
    }

    public function test_product_inventory_deletion_uses_the_configured_api_and_accepts_missing_records(): void
    {
        Http::fake([
            '*' => Http::response([], 404),
        ]);

        $deleted = app(InventoryApiClient::class)->deleteProductInventory(12);

        $this->assertTrue($deleted);
        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'DELETE'
                && $request->url() === rtrim(config('services.inventory.url'), '/') . '/inventory/12';
        });
    }

    public function test_it_reads_stock_from_an_id_to_quantity_map(): void
    {
        Http::fake([
            '*/inventory/batch' => Http::response([
                'data' => [
                    '12' => 7,
                    '24' => 3,
                ],
            ]),
        ]);

        $stock = app(InventoryApiClient::class)->getBatchStock([12, 24]);

        $this->assertSame([12 => 7, 24 => 3], $stock);
    }

    public function test_it_reads_stock_from_a_list_of_inventory_records(): void
    {
        Http::fake([
            '*/inventory/batch' => Http::response([
                'data' => [
                    ['product_id' => 12, 'quantity' => 7],
                    ['product_id' => 24, 'quantity' => 3],
                ],
            ]),
        ]);

        $stock = app(InventoryApiClient::class)->getBatchStock([12, 24]);

        $this->assertSame([12 => 7, 24 => 3], $stock);
    }
}
