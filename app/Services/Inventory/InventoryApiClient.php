<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class InventoryApiClient implements InventoryServiceInterface
{
    protected string $grpcHost;
    protected string $httpBaseUrl;

    public function __construct()
    {
        // عنوان سيرفر gRPC للعمليات الحرجة (GetStock, ReserveStock, RollbackStock)
        $this->grpcHost = 'host.docker.internal:50051';

        // عنوان خدمة المستودع عبر HTTP للعمليات الإدارية (create, update, delete)
        // مع إزالة /api النهائية إن وُجدت في INVENTORY_SERVICE_URL لتجنب /api/api
        $rawUrl = rtrim((string) env('INVENTORY_SERVICE_URL', 'http://ecom_inventory_app:8001'), '/');
        $this->httpBaseUrl = preg_replace('#/api$#', '', $rawUrl) ?? $rawUrl;
    }

    private function resolveTraceId(?string $explicitTraceId = null): string
    {
        if (is_string($explicitTraceId) && $explicitTraceId !== '') {
            return $explicitTraceId;
        }

        if (app()->bound('request')) {
            $headerTrace = request()->header('X-Trace-ID') ?? request()->header('x-trace-id');
            if (is_string($headerTrace) && $headerTrace !== '') {
                return $headerTrace;
            }
        }

        return (string) Str::uuid();
    }

    private function createGrpcClient(): object
    {
        return new \Inventory\InventoryServiceClient($this->grpcHost, [
            'credentials' => call_user_func(['Grpc\\ChannelCredentials', 'createInsecure']),
        ]);
    }

    private function writeTraceLog(
        string $protocol,
        string $methodOrEndpoint,
        string $traceId,
        array $params,
        mixed $output,
        string $status
    ): void {
        $logPayload = [
            'timestamp'       => now()->format('Y-m-d H:i:s.v'),
            'trace_id'        => $traceId,
            'service'         => 'ECOMMERCE-API (' . ($protocol === 'gRPC / Protobuf' ? 'gRPC Client' : 'HTTP Client') . ')',
            'protocol'        => $protocol,
            'operation'       => $methodOrEndpoint,
            'parameters_sent' => $params,
            'output_returned' => $output,
            'status'          => $status,
        ];

        Log::channel('single')->info(
            "TRACE_JSON::\n" . json_encode($logPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * 1. جلب المخزون لمجموعة منتجات (GetStock) عبر gRPC
     */
    public function getBatchStock(array $productIds): array
    {
        $traceId = $this->resolveTraceId();
        $formattedStock = [];

        try {
            $client = $this->createGrpcClient();

            foreach ($productIds as $productId) {
                $pid = (int) $productId;
                $request = new \Inventory\StockRequest();
                $request->setProductId($pid);

                $metadata = ['x-trace-id' => [$traceId]];

                list($response, $status) = $client->GetStock($request, $metadata)->wait();

                if ($status->code === 0 && $response) {
                    $formattedStock[$pid] = is_callable([$response, 'getQuantity'])
                        ? (int) call_user_func([$response, 'getQuantity'])
                        : 0;
                } else {
                    $formattedStock[$pid] = 0;
                }
            }

            $this->writeTraceLog(
                'gRPC / Protobuf',
                'GetStock',
                $traceId,
                ['product_ids' => array_map('intval', $productIds)],
                $formattedStock,
                'Batch stock retrieved successfully via gRPC'
            );

            return $formattedStock;
        } catch (Throwable $e) {
            Log::error('gRPC Batch Stock Error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * 2. إنشاء مخزون جديد عبر HTTP عادي
     */
    public function createStock(int $productId, int $quantity): bool
    {
        $traceId = $this->resolveTraceId();
        $payload = ['product_id' => $productId, 'quantity' => $quantity];

        try {
            $response = Http::withHeaders([
                'X-Trace-ID' => $traceId,
                'Accept'     => 'application/json',
            ])->timeout(10)->post("{$this->httpBaseUrl}/api/inventory/stock", $payload);

            $success = $response->successful();

            $this->writeTraceLog(
                'HTTP / REST',
                'POST /api/inventory/stock',
                $traceId,
                $payload,
                ['http_status' => $response->status(), 'body' => $response->json() ?? $response->body()],
                $success ? 'CreateStock succeeded via HTTP' : 'CreateStock failed via HTTP'
            );

            return $success;
        } catch (Throwable $e) {
            Log::error('HTTP Create Stock Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 3. تحديث المخزون عبر HTTP عادي
     */
    public function updateStock(int $productId, int $quantity): bool
    {
        $traceId = $this->resolveTraceId();
        $payload = ['quantity' => $quantity];

        try {
            $response = Http::withHeaders([
                'X-Trace-ID' => $traceId,
                'Accept'     => 'application/json',
            ])->timeout(10)->put("{$this->httpBaseUrl}/api/inventory/stock/{$productId}", $payload);

            $success = $response->successful();

            $this->writeTraceLog(
                'HTTP / REST',
                "PUT /api/inventory/stock/{$productId}",
                $traceId,
                ['product_id' => $productId, 'quantity' => $quantity],
                ['http_status' => $response->status(), 'body' => $response->json() ?? $response->body()],
                $success ? 'UpdateStock succeeded via HTTP' : 'UpdateStock failed via HTTP'
            );

            return $success;
        } catch (Throwable $e) {
            Log::error('HTTP Update Stock Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 4. حذف المخزون عبر HTTP عادي
     */
    public function deleteStock(int $productId): bool
    {
        $traceId = $this->resolveTraceId();

        try {
            $response = Http::withHeaders([
                'X-Trace-ID' => $traceId,
                'Accept'     => 'application/json',
            ])->timeout(10)->delete("{$this->httpBaseUrl}/api/inventory/stock/{$productId}");

            $success = $response->successful();

            $this->writeTraceLog(
                'HTTP / REST',
                "DELETE /api/inventory/stock/{$productId}",
                $traceId,
                ['product_id' => $productId],
                ['http_status' => $response->status(), 'body' => $response->json() ?? $response->body()],
                $success ? 'DeleteStock succeeded via HTTP' : 'DeleteStock failed via HTTP'
            );

            return $success;
        } catch (Throwable $e) {
            Log::error('HTTP Delete Stock Error: ' . $e->getMessage());
            return false;
        }
    }

    public function deleteProductInventory(int $productId): bool
    {
        $inventoryApiUrl = rtrim((string) config('services.inventory.url', "{$this->httpBaseUrl}/api"), '/');
        $response = Http::timeout(3)->delete("{$inventoryApiUrl}/inventory/{$productId}");

        return $response->successful() || $response->status() === 404;
    }

    /**
     * 5. حجز الكمية (ReserveStock) عبر gRPC
     */
    public function reserveStock(int $productId, int $quantity): array
    {
        return $this->executeReserveStock($productId, $quantity, null);
    }

    /**
     * 6. استعادة / إرجاع الكمية (RollbackStock) عبر gRPC
     */
    public function restoreStock(int $productId, int $quantity, ?string $traceId = null): bool
    {
        $resolvedTraceId = $this->resolveTraceId($traceId);

        try {
            $client = $this->createGrpcClient();

            $request = new \Inventory\RollbackRequest();
            $request->setProductId($productId);
            $request->setQuantity($quantity);

            $metadata = [
                'x-trace-id' => [$resolvedTraceId],
            ];

            list($response, $status) = $client->RollbackStock($request, $metadata)->wait();

            $success = (
                $status->code === 0
                && $response
                && is_callable([$response, 'getSuccess'])
                && (bool) call_user_func([$response, 'getSuccess'])
            );

            $this->writeTraceLog(
                'gRPC / Protobuf',
                'RollbackStock',
                $resolvedTraceId,
                ['product_id' => $productId, 'quantity' => $quantity],
                ['success' => $success],
                $success ? 'Stock rolled back successfully via gRPC' : 'Rollback failed'
            );

            return $success;
        } catch (Throwable $e) {
            Log::error('gRPC Rollback Stock Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 7. حجز الكمية مع تمرير Trace ID صريح عبر gRPC
     */
    public function reserveStockWithCorrelation(int $productId, int $quantity, ?string $traceId = null): array
    {
        return $this->executeReserveStock($productId, $quantity, $traceId);
    }

    private function executeReserveStock(int $productId, int $quantity, ?string $explicitTraceId = null): array
    {
        $traceId = $this->resolveTraceId($explicitTraceId);

        try {
            $client = $this->createGrpcClient();

            $request = new \Inventory\ReserveRequest();
            $request->setProductId($productId);
            $request->setQuantity($quantity);

            $metadata = [
                'x-trace-id' => [$traceId],
            ];

            list($response, $status) = $client->ReserveStock($request, $metadata)->wait();

            if ($status->code !== 0) {
                throw new \Exception("gRPC Error: " . $status->details);
            }

            $responseData = [
                'success' => is_callable([$response, 'getSuccess'])
                    && (bool) call_user_func([$response, 'getSuccess']),
                'message' => is_callable([$response, 'getMessage'])
                    ? (string) call_user_func([$response, 'getMessage'])
                    : '',
            ];

            $this->writeTraceLog(
                'gRPC / Protobuf',
                'ReserveStock',
                $traceId,
                ['product_id' => $productId, 'quantity' => $quantity],
                $responseData,
                $responseData['success'] ? 'Stock reserved successfully via gRPC' : 'Inventory reservation failed'
            );

            return $responseData;
        } catch (Throwable $e) {
            Log::error('gRPC Reserve Stock Error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'خدمة المستودع (gRPC) غير متاحة: ' . $e->getMessage()];
        }
    }
}