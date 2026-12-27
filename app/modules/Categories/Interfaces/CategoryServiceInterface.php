<?php

namespace App\Modules\Categories\Interfaces;

interface CategoryServiceInterface
{
    public function categoryExists(int $categoryId): bool;
    public function getCategoriesList(): array ;
} 