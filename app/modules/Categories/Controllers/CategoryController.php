<?php

namespace App\Modules\Categories\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Categories\Models\Category;
use App\Modules\Products\Interfaces\ProductServiceInterface;
use App\Modules\Users\Interfaces\UserServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CategoryController extends Controller
{
    protected UserServiceInterface $userService;
    protected ProductServiceInterface $productService;

    // مفتاح كاش موحد لإدارة التصنيفات
    protected string $cacheKey = 'categories_all_paginated';

    public function __construct(
        UserServiceInterface $userService,
        ProductServiceInterface $productService
    ) {
        $this->userService = $userService;
        $this->productService = $productService;
    }

public function index(Request $request)
    {
        $page = $request->get('page', 1);
        $currentCacheKey = "{$this->cacheKey}_page_{$page}";

        // 1. جلب البيانات من الكاش أو تخزينها لمدة ساعة (3600 ثانية)
        $categories = Cache::remember($currentCacheKey, 3600, function () {
            return Category::latest()->paginate(10);
        });

        // 2. [الحل الجذري]: توليد بصمة (ETag) ثابتة وذكية تعتمد على أحدث تعديل وأعداد IDs الصفحة الحالية
        $lastUpdated = Category::max('updated_at'); // أحدث تاريخ تعديل في جدول التصنيفات
        $categoryIds = $categories->getCollection()->pluck('id')->toArray();
        
        // الـ ETag لن يتغير أبداً إلا إذا تم تعديل أو حذف أو إضافة تصنيف حقيقي!
        $etag = md5(json_encode($categoryIds) . '-' . $lastUpdated . '-' . $page);

        // 3. بناء الرد مع إعدادات الـ Cache والـ ETag
        $response = response()->json([
            'status' => true,
            'message' => 'تم جلب التصنيفات بنجاح',
            'data' => $categories,
        ], 200)->setEtag($etag);

       
        // التحقق من التطابق وإرجاع 304 فوراَ
        

        // التحقق من الـ If-None-Match وإرجاع 304 تلقائياً إذا تطابقت البصمة
        if ($request->header('If-None-Match') === $etag || $response->isNotModified($request)) {
            return response()->noContent(304);
        }

        return $response;
    }

    public function store(Request $request)
    {
        $userId = $this->userService->getCurrentUserId($request);

        if (!$this->userService->isAdmin($userId)) {
            abort(403, 'غير مصرح لك بإنشاء تصنيف.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $category = Category::create($validated);

        // **Cache Invalidation:** مسح الكاش القديم لأن هناك تصنيفاً جديداً أُضيف
        $this->clearCategoriesCache();

        return response()->json([
            'status' => true,
            'message' => 'تمت إضافة التصنيف بنجاح',
            'data' => $category,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $userId = $this->userService->getCurrentUserId($request);

        if (!$this->userService->isAdmin($userId)) {
            abort(403, 'غير مصرح لك بتعديل هذا التصنيف.');
        }

        $category = Category::findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
        ]);

        $category->update($validated);

        // **Cache Invalidation:** مسح الكاش لضمان ظهور التعديلات الجديدة
        $this->clearCategoriesCache();

        return response()->json([
            'status' => true,
            'message' => 'تم تعديل التصنيف بنجاح',
            'data' => $category->fresh(),
        ], 200);
    }

    public function destroy(Request $request, $id)
    {
        $userId = $this->userService->getCurrentUserId($request);

        if (!$this->userService->isAdmin($userId)) {
            abort(403, 'غير مصرح لك بحذف هذا التصنيف.');
        }

        $category = Category::findOrFail($id);

        $this->productService->handleCategoryDeletion($id);
        $category->delete();

        // **Cache Invalidation:** مسح الكاش بعد عملية الحذف
        $this->clearCategoriesCache();

        return response()->json([
            'status' => true,
            'message' => 'تم حذف التصنيف وجميع منتجاته ومخزونها الخارجي بنجاح.',
        ], 200);
    }

    /**
     * دالة مساعدة لمسح صفحات الكاش الخاصة بالتصنيفات
     */
    protected function clearCategoriesCache()
    {
        // مسح أول 10 صفحات (أو يمكن استخدام Tags إذا كان السيرفر يدعمها مثل Redis)
        for ($i = 1; $i <= 10; $i++) {
            Cache::forget("{$this->cacheKey}_page_{$i}");
        }
    }
}