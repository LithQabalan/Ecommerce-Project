<?php

namespace App\Modules\Products\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Categories\Interfaces\CategoryServiceInterface;
use App\Modules\Products\Models\Product;
use App\Services\Inventory\InventoryServiceInterface;
use App\Modules\Users\Interfaces\UserServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProductController extends Controller
{
    protected InventoryServiceInterface $inventoryClient;
    protected CategoryServiceInterface $categoryService;
    private UserServiceInterface $userService;

    // حقن الخدمات
    public function __construct(
        InventoryServiceInterface $inventoryClient,
        CategoryServiceInterface $categoryService,
        UserServiceInterface $userService
    ) {
        $this->inventoryClient = $inventoryClient;
        $this->categoryService = $categoryService;
        $this->userService = $userService;
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'category_id' => [
                'sometimes',
                'required',
                'integer',
                function ($attribute, $value, $fail) {
                    if (!$this->categoryService->categoryExists($value)) {
                        $fail('التصنيف المحدد غير موجود.');
                    }
                },
            ],
        ]);

        $page = $request->get('page', 1);
        $categoryId = $request->get('category_id', 'all');
        $cacheKey = "products_page_{$page}_cat_{$categoryId}";

        $products = Cache::remember($cacheKey, 300, function () use ($validated) {
            $query = Product::query();

            if (isset($validated['category_id'])) {
                $query->where('category_id', $validated['category_id']);
            }

            $paginatedProducts = $query->latest()->paginate(10);

            $productIds = $paginatedProducts->getCollection()->pluck('id')->toArray();

            $stockData = [];
            if (!empty($productIds)) {
                $rawStockData = $this->inventoryClient->getBatchStock($productIds);
                foreach ($rawStockData as $id => $qty) {
                    $stockData[(int)$id] = (int)$qty;
                }
            }

            $allCategories = $this->categoryService->getCategoriesList();
            $categoriesMap = collect($allCategories)->keyBy('id')->toArray();

            $paginatedProducts->getCollection()->transform(
                function (Product $product) use ($stockData, $categoriesMap) {
                    $product->setAttribute('image', "storage/" . $product->image);
                    $stock = $stockData[(int)$product->id] ?? 0;
                    $product->setAttribute('stock', $stock);
                    $product->setAttribute('stock_status', $stock > 0 ? 'متاح' : 'نفذت الكمية');
                    $product->setAttribute('category', $categoriesMap[$product->category_id] ?? null);
                    return $product;
                }
            );

            return $paginatedProducts;
        });

        // 2. [تطبيق الـ ETag والـ 304 Caching]:
        $etag = md5(json_encode($products));

        if ($request->header('If-None-Match') === $etag) {
            return response()->noContent(304);
        }

        return response()->json([
            'status' => true,
            'message' => 'تم جلب المنتجات بنجاح',
            'data' => $products,
        ], 200)->setEtag($etag);
    }

    public function store(Request $request)
    {
        $userId = $this->userService->getCurrentUserId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'category_id' => [
                'required',
                'integer',
                function ($attribute, $value, $fail) {
                    if (!$this->categoryService->categoryExists($value)) {
                        $fail('التصنيف المحدد غير موجود.');
                    }
                },
            ],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $imagePath = null;

        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('products', 'public');
            if (!$imagePath) {
                throw new \RuntimeException('فشل في تخزين صورة المنتج');
            }
            $validated['image'] = $imagePath;
        }

        $product = null;

        try {
            // 1. إنشاء المنتج محلياً أولاً
            $product = Product::create($validated);

            // 2. إنشاء المخزون في خدمة المستودع الخارجية عبر HTTP
            $inventoryResponse = $this->inventoryClient->createStock($product->id, (int) $request->stock);

            if (!$inventoryResponse) {
                throw new \RuntimeException('فشل إنشاء المخزون في خدمة المستودع الخارجية.');
            }

            // 3. مسح الكاش
            $this->clearProductsCache();
            $product->load('category');

            return response()->json([
                'status' => true,
                'message' => 'تمت إضافة المنتج ومخزونه بنجاح',
                'data' => $product,
            ], 201);

        } catch (Throwable $exception) {
            Log::error('Product store failed, rolling back local product: ' . $exception->getMessage());

            // حذف الصورة المحلية إن وجدت
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            // حذف المنتج المحلي إن وجد حتى لا يبقى يتيماً بدون مخزون
            if ($product && $product->exists) {
                $product->delete();
            }

            return response()->json([
                'status' => false,
                'message' => 'حدث خطأ حقيقي وتم التراجع: ' . $exception->getMessage()
            ], 503);
        }
    }

    public function update(Request $request, $id)
    {
        $userId = $this->userService->getCurrentUserId($request);
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'stock' => ['sometimes', 'required', 'integer', 'min:0'],
            'category_id' => [
                'sometimes',
                'required',
                'integer',
                function ($attribute, $value, $fail) {
                    if (!$this->categoryService->categoryExists($value)) {
                        $fail('التصنيف المحدد غير موجود.');
                    }
                },
            ],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $newImagePath = null;
        if ($request->hasFile('image')) {
            $newImagePath = $request->file('image')->store('products', 'public');
            if (!$newImagePath) {
                throw new \RuntimeException('فشل في تخزين صورة المنتج الجديدة');
            }
            $validated['image'] = $newImagePath;
        }

        DB::beginTransaction();

        try {
            $product->fill($validated);
            $product->save();

            if ($request->has('stock')) {
                $success = $this->inventoryClient->updateStock($product->id, (int) $request->stock);

                if (!$success) {
                    throw new \RuntimeException('فشل تحديث المخزون في المستودع الخارجي.');
                }
            }

            DB::commit();
            $this->clearProductsCache();

            return response()->json([
                'status' => true,
                'message' => 'تم تحديث المنتج بنجاح',
                'data' => $product->load('category'),
            ]);

        } catch (Throwable $exception) {
            DB::rollBack();

            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            return response()->json([
                'status' => false,
                'message' => 'حدث خطأ: ' . $exception->getMessage() . ' - تم التراجع عن كافة التعديلات.'
            ], 503);
        }
    }

    public function destroy(Request $request, $id)
    {
        $userId = $this->userService->getCurrentUserId($request);
        $product = Product::findOrFail($id);

        $imagePath = $product->image;

        $success = $this->inventoryClient->deleteStock((int) $id);

        if (!$success) {
            abort(503, 'فشل الاتصال بخدمة المستودع أو حذف المنتج منها، لم يتم الحذف محلياً.');
        }

        $product->delete();

        if ($imagePath !== null) {
            $storagePath = str_replace('storage/', '', $imagePath);
            Storage::disk('public')->delete($storagePath);
        }

        // مسح الكاش فوراً
        $this->clearProductsCache();

        return response()->json([
            'status' => true,
            'message' => 'تم حذف المنتج من التطبيق الأساسي والمستودع بنجاح',
        ], 200);
    }

    /**
     * دالة مسح الكاش المضمونة 100%
     */
    private function clearProductsCache()
    {
        Cache::flush();
    }
}