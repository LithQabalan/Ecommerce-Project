<?php

namespace App\Services\Inventory;

interface InventoryServiceInterface
{
    public function getBatchStock(array $productIds): array;

    public function createStock(int $productId, int $quantity): bool;

    public function updateStock(int $productId, int $quantity): bool;

    public function deleteStock(int $productId): bool;

    public function deleteProductInventory(int $productId): bool;

    public function reserveStock(int $productId, int $quantity): array;

    public function restoreStock(int $productId, int $quantity, ?string $traceId = null): bool;

    public function reserveStockWithCorrelation(int $productId, int $quantity, ?string $traceId = null): array;
}
