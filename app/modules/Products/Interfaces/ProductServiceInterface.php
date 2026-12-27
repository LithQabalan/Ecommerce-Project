<?php

namespace App\Modules\Products\Interfaces;

interface ProductServiceInterface
{
    public function exists(int $productId): bool;
    public function handleCategoryDeletion(int $categoryId): void;
    public function getProductDetails(int $productId): ?array;
}