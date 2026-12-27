<?php

namespace App\Modules\Products\Services;

use App\Modules\Products\Interfaces\ProductServiceInterface;
use App\Modules\Products\Models\Product;
use App\Services\Inventory\InventoryServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProductService implements ProductServiceInterface
{
    public function __construct(private InventoryServiceInterface $inventoryClient)
    {
    }

    public function getProductDetails(int $productId): ?array
    {
        $product = Product::find($productId);

        if (!$product) {
            return null;
        }

        return [
            'id' => $product->id,
            'name' => $product->name,
            'price' => $product->price,
            'category_id' => $product->category_id,
            'image' => "storage/" . $product->image,
        ];
    }

    public function exists(int $productId): bool
    {
        return Product::where('id', $productId)->exists();
    }

    public function handleCategoryDeletion(int $categoryId): void
    {
        $products = Product::where('category_id', $categoryId)->get();

        if ($products->isEmpty()) {
            return; 
        }

        foreach ($products as $product) {
            try {
                if (!$this->inventoryClient->deleteProductInventory((int) $product->id)) {
                    throw new \Exception("فشل الاتصال بخدمة المستودع للمنتج [{$product->name}]");
                }
            } catch (Throwable $e) {
                throw new \Exception('حدث خطأ أو Timeout أثناء الاتصال بسيرفر المستودع الخارجي: ' . $e->getMessage());
            }
        }

        DB::transaction(function () use ($products) {
            foreach ($products as $product) {
                $imagePath = $product->image;
                $product->delete();

                if ($imagePath !== null) {
                    $storagePath = str_replace('storage/', '', $imagePath);
                    Storage::disk('public')->delete($storagePath);
                }
            }
        });
    }
}