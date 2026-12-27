<?php
namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Jobs\SendOrderEmailJob;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Interfaces\ProductServiceInterface;
use App\Services\Inventory\InventoryServiceInterface;
use App\Modules\Users\Interfaces\UserServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderController extends Controller
{
    protected InventoryServiceInterface $inventoryClient;
    protected ProductServiceInterface $productService;
    private UserServiceInterface $userService;

    public function __construct(
        InventoryServiceInterface $inventoryClient,
        ProductServiceInterface $productService,
        UserServiceInterface $userService
    ) {
        $this->inventoryClient = $inventoryClient;
        $this->productService = $productService;
        $this->userService = $userService;
    }

    public function store(Request $request)
    {
        // 1. التقاط الـ Trace-ID القادم من الـ Middleware (أو الهيدر)
        $traceId = $request->header('X-Trace-ID');

        $userCurrentId = $this->userService->getCurrentUserId($request);

        if ($this->userService->isAdmin($userCurrentId)) {
            abort(403, 'غير مصرح لك بإنشاء طلب.');
        }

        $request->validate([
            'shipping_address' => ['required', 'array'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $totalAmount = 0;
        $itemsToInsert = [];

        try {
            foreach ($request->items as $itemData) {
                $productId = $itemData['product_id'];
                $quantity = $itemData['quantity'];

                if (!$this->productService->exists($productId)) {
                    abort(404, "المنتج برقم [{$productId}] غير موجود.");
                }

                // 2. تمرير الـ Trace-ID إلى خدمة المستودع مع طلب الحجز
                $reserved = $this->inventoryClient->reserveStock($productId, $quantity);

                if (!isset($reserved['success']) || !$reserved['success']) {
                    abort(422, $reserved['message'] ?? 'فشل حجز المنتجات من المستودع.');
                }

                $productDetails = $this->productService->getProductDetails($productId);
                if (!$productDetails) {
                    abort(404, "تعذر جلب تفاصيل المنتج برقم [{$productId}].");
                }
                
                $totalAmount += ($productDetails['price'] * $quantity);

                $itemsToInsert[] = [
                    'product_id' => $productId,
                    'quantity' => $quantity,
                ];
            }

            $order = DB::transaction(function () use ($request, $totalAmount, $itemsToInsert, $userCurrentId, $traceId) {
                $order = Order::create([
                    'user_id' => $userCurrentId,
                    'status' => 'pending',
                    'total_amount' => $totalAmount,
                    'shipping_address' => $request->shipping_address,
                ]);

                $order->items()->createMany($itemsToInsert);

                try {
                    broadcast(new \App\Modules\Orders\Events\NewOrderCreated($order->fresh()->load('items')))->toOthers();
                } catch (Throwable $e) {
                    Log::warning('Failed to broadcast NewOrderCreated event: ' . $e->getMessage());
                }

                try {
                    // 3. تمرير الـ Trace-ID إلى مهمة الطابور (Worker)
                    SendOrderEmailJob::dispatch(
                        $order->toArray(), 
                        $this->userService->getUserEmail($userCurrentId),
                        $traceId
                    );
                } catch (Throwable $e) {
                    Log::warning('Failed to dispatch SendOrderEmailJob: ' . $e->getMessage());  
                }

                return $order;
            });

            $this->clearOrdersCache();

            // إرجاع الرد الناجح (الـ Middleware سيقوم بالتقاط هذا الرد وتسجيله بصيغة TRACE_JSON تلقائياً)
            return response()->json([
                'status' => true,
                'message' => 'تم إنشاء الطلب بنجاح.',
                'trace_id' => $traceId,
                'data' => $order->load('items')
            ], 201);

        } catch (Throwable $e) {
            throw $e;
        }
    }

    public function index(Request $request)
    {
        $userCurrentId = $this->userService->getCurrentUserId($request);
        $isAdmin = $this->userService->isAdmin($userCurrentId);
        $page = $request->get('page', 1);

        $cacheKey = $isAdmin ? "orders_admin_page_{$page}" : "orders_user_{$userCurrentId}_page_{$page}";

        $orders = Cache::remember($cacheKey, 300, function () use ($userCurrentId, $isAdmin) {
            $query = Order::with(['items'])->latest();

            if (!$isAdmin) {
                $query->where('user_id', $userCurrentId);
            }

            return $query->paginate(10);
        });

        return response()->json([
            'status' => true,
            'message' => 'تم جلب الطلبات بنجاح (من الكاش)',
            'data' => $orders
        ], 200);
    }

    public function show(Request $request, $id)
    {
        $order = Order::findOrFail($id);
        $userCurrentId = $this->userService->getCurrentUserId($request);

        if (!$this->userService->isAdmin($userCurrentId) && $order->user_id !== $userCurrentId) {
            abort(403, 'غير مصرح لك برؤية هذا الطلب.');
        }

        $order->load(['items']);

        return response()->json([
            'status' => true,
            'message' => 'تم جلب الطلب بنجاح.',
            'data' => $order
        ], 200);
    }

    public function updateStatus(Request $request, $id)
    {
        $order = Order::with('items')->findOrFail($id);

        $request->validate([
            'status' => 'required|string|in:pending,paid,shipped,completed,cancelled',
        ]);

        $currentStatus = trim($order->status);
        $newStatus = $request->status;

        if ($currentStatus === $newStatus) {
            return response()->json([
                'status' => true,
                'message' => 'لم يتم تغيير شيء، حالة الطلب هي أساساً ' . $currentStatus,
                'data' => $order
            ], 200);
        }

        if ($currentStatus === 'completed' || $currentStatus === 'cancelled') {
            abort(400, 'لا يمكن تعديل طلب مكتمل أو ملغى مسبقاً.');
        }

        $allowedTransitions = [
            'pending'   => ['paid', 'cancelled'],
            'paid'      => ['shipped', 'cancelled'],
            'shipped'   => ['completed'],
        ];

        if (!isset($allowedTransitions[$currentStatus]) || !in_array($newStatus, $allowedTransitions[$currentStatus])) {
            abort(422, "لا يمكن الانتقال من حالة [{$currentStatus}] إلى حالة [{$newStatus}] مباشرة.");
        }

        $isCancelling = ($newStatus === 'cancelled');

        if ($isCancelling) {
            $traceId = $request->header('X-Trace-ID');
            foreach ($order->items as $item) {
                $restored = $this->inventoryClient->restoreStock($item->product_id, $item->quantity);

                if (!$restored) {
                    abort(503, 'فشل تحديث المستودع الخارجي، تعذر إلغاء الطلب.');
                }
            }
        }

        DB::transaction(function () use (&$order, $newStatus) {
            $order = Order::where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $order->status = $newStatus;
            $order->save();
        });

        $this->clearOrdersCache();
        try {
            broadcast(new \App\Modules\Orders\Events\OrderStatusUpdated($order->fresh()->load('items')))->toOthers();
        } catch (Throwable $e) {
            Log::warning('Failed to broadcast OrderStatusUpdated event: ' . $e->getMessage());
        }
    

        return response()->json([
            'status' => true,
            'message' => 'تم تحديث حالة الطلب بنجاح.',
            'data' => $order->fresh()->load('items')
        ], 200);
    }

    private function clearOrdersCache()
    {
        Cache::flush();
    }
}