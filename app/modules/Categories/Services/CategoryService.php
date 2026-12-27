<?php

namespace App\modules\Categories\Services;

use App\Modules\Categories\Interfaces\CategoryServiceInterface;
use App\Modules\Categories\Models\Category;

class CategoryService implements CategoryServiceInterface
{
    public function categoryExists(int $categoryId): bool
    {
        return Category::where('id', $categoryId)->exists();
    }

    public function getCategoriesList(): array
    {
        return Category::all()->toArray();
    }
   
}
