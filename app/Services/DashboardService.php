<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Profile;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class DashboardService
{
    public function __construct(
        protected DashboardCacheInvalidator $cacheInvalidator
    ) {}

    public function getMetrics(): array
    {
        if (! $this->cacheInvalidator->isEnabled()) {
            return $this->loadMetricsFromDatabase();
        }

        $storeName = $this->cacheInvalidator->storeName();
        $ttl = (int) config('admin.redis.dashboard_cache_ttl_seconds', 60);
        $lockSeconds = (int) config('admin.redis.dashboard_lock_seconds', 10);
        $lockWaitSeconds = (int) config('admin.redis.dashboard_lock_wait_seconds', 3);

        $loadedMetrics = null;
        $hasLoadedFromDb = false;

        try {
            $store = Cache::store($storeName);
            $cached = $store->get(DashboardCacheInvalidator::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }

            if (method_exists($store, 'lock')) {
                try {
                    return $store->lock(DashboardCacheInvalidator::LOCK_KEY, $lockSeconds)
                        ->block($lockWaitSeconds, function () use ($store, $ttl, &$loadedMetrics, &$hasLoadedFromDb): array {
                            $rechecked = $store->get(DashboardCacheInvalidator::CACHE_KEY);
                            if (is_array($rechecked)) {
                                return $rechecked;
                            }

                            $loadedMetrics = $this->loadMetricsFromDatabase();
                            $hasLoadedFromDb = true;
                            $store->put(DashboardCacheInvalidator::CACHE_KEY, $loadedMetrics, $ttl);

                            return $loadedMetrics;
                        });
                } catch (LockTimeoutException $e) {
                    Log::warning('Timed out waiting for dashboard metrics cache lock; falling back to DB: ' . $e->getMessage());

                    $rechecked = $store->get(DashboardCacheInvalidator::CACHE_KEY);
                    if (is_array($rechecked)) {
                        return $rechecked;
                    }

                    return $this->loadMetricsFromDatabase();
                }
            }

            $loadedMetrics = $this->loadMetricsFromDatabase();
            $hasLoadedFromDb = true;
            $store->put(DashboardCacheInvalidator::CACHE_KEY, $loadedMetrics, $ttl);

            return $loadedMetrics;
        } catch (Throwable $e) {
            if ($hasLoadedFromDb && is_array($loadedMetrics)) {
                Log::warning('Redis dashboard cache write failed after DB load; returning DB metrics: ' . $e->getMessage());

                return $loadedMetrics;
            }

            Log::warning('Redis dashboard cache failed; falling back to DB: ' . $e->getMessage());

            return $this->loadMetricsFromDatabase();
        }
    }

    public function loadMetricsFromDatabase(): array
    {
        $productStats = DB::table('products')
            ->selectRaw('COUNT(*) AS total_products, COALESCE(SUM(CASE WHEN active THEN 1 ELSE 0 END), 0) AS active_products')
            ->first();

        $totalProducts = (int) ($productStats->total_products ?? 0);
        $activeProducts = (int) ($productStats->active_products ?? 0);
        $totalCustomers = (int) Profile::where('role', 'customer')->count();

        $orderStats = DB::table('orders')
            ->selectRaw("
                COUNT(*) AS total_orders,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_orders,
                COALESCE(SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END), 0) AS processing_orders,
                COALESCE(SUM(CASE WHEN status = 'received' THEN 1 ELSE 0 END), 0) AS received_orders,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) AS completed_orders,
                COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_orders,
                COALESCE(SUM(CASE WHEN status IN ('processing', 'received', 'completed') THEN total ELSE 0 END), 0) AS total_revenue
            ")
            ->first();

        $totalOrders = (int) ($orderStats->total_orders ?? 0);
        $pendingOrders = (int) ($orderStats->pending_orders ?? 0);
        $processingOrders = (int) ($orderStats->processing_orders ?? 0);
        $receivedOrders = (int) ($orderStats->received_orders ?? 0);
        $completedOrders = (int) ($orderStats->completed_orders ?? 0);
        $cancelledOrders = (int) ($orderStats->cancelled_orders ?? 0);
        $totalRevenue = (int) ($orderStats->total_revenue ?? 0);

        $recentOrders = Order::with(['orderItems', 'profile'])
            ->latest()
            ->take(6)
            ->get()
            ->map(static fn (Order $order): array => [
                'id' => (string) $order->id,
                'user_id' => (string) $order->user_id,
                'customer_name' => $order->profile?->display_name ?? ('Customer ' . substr((string) $order->user_id, 0, 6)),
                'status' => (string) $order->status,
                'total' => (int) $order->total,
                'formatted_total' => $order->formatted_total,
                'created_at' => $order->created_at?->toIso8601String(),
                'created_at_display' => $order->created_at?->format('Y-m-d H:i') ?? '',
                'items_count' => $order->orderItems->count(),
                'items' => $order->orderItems->map(static fn ($item): array => [
                    'id' => (string) $item->id,
                    'product_id' => $item->product_id ? (string) $item->product_id : null,
                    'product_name' => (string) $item->product_name,
                    'unit_price' => (int) $item->unit_price,
                    'quantity' => (int) $item->quantity,
                    'line_total' => (int) $item->line_total,
                ])->all(),
            ])
            ->all();

        return [
            'total_products' => $totalProducts,
            'active_products' => $activeProducts,
            'total_customers' => $totalCustomers,
            'total_orders' => $totalOrders,
            'pending_orders' => $pendingOrders,
            'processing_orders' => $processingOrders,
            'received_orders' => $receivedOrders,
            'completed_orders' => $completedOrders,
            'cancelled_orders' => $cancelledOrders,
            'total_revenue' => $totalRevenue,
            'formatted_total_revenue' => 'NT$ ' . number_format($totalRevenue),
            'recent_orders' => $recentOrders,
        ];
    }
}
