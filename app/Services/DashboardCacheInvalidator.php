<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class DashboardCacheInvalidator
{
    public const CACHE_KEY = 'orderflow:dashboard:metrics:summary';
    public const LOCK_KEY = 'orderflow:dashboard:metrics:lock';

    public function isEnabled(): bool
    {
        return (bool) config('admin.redis.enabled', false);
    }

    public function storeName(): string
    {
        return (string) config('admin.redis.cache_store', 'redis');
    }

    public function evictAfterCommit(): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        DB::afterCommit(function (): void {
            $this->evictNow();
        });
    }

    public function evictNow(): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        try {
            Cache::store($this->storeName())->forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            Log::warning('Failed to evict dashboard metrics cache: ' . $e->getMessage());
        }
    }
}
