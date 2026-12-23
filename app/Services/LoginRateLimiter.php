<?php

namespace App\Services;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class LoginRateLimiter
{
    public function maxAttempts(): int
    {
        return max(1, (int) config('admin.rate_limit.login_max_attempts', 5));
    }

    public function decaySeconds(): int
    {
        return max(1, (int) config('admin.rate_limit.login_decay_seconds', 60));
    }

    public function storeName(): string
    {
        return (bool) config('admin.redis.enabled', false)
            ? (string) config('admin.redis.cache_store', 'redis')
            : (string) config('cache.default', 'array');
    }

    protected function limiter(): RateLimiter
    {
        return new RateLimiter(Cache::store($this->storeName()));
    }

    public function tooManyAttempts(string $key): bool
    {
        try {
            return $this->limiter()->tooManyAttempts($key, $this->maxAttempts());
        } catch (Throwable $e) {
            Log::warning("Login rate limiter check failed for key '{$key}'; failing open: " . $e->getMessage());

            return false;
        }
    }

    public function hit(string $key): int
    {
        try {
            return $this->limiter()->hit($key, $this->decaySeconds());
        } catch (Throwable $e) {
            Log::warning("Login rate limiter hit failed for key '{$key}'; failing open: " . $e->getMessage());

            return 0;
        }
    }

    public function clear(string $key): void
    {
        try {
            $this->limiter()->clear($key);
        } catch (Throwable $e) {
            Log::warning("Login rate limiter clear failed for key '{$key}': " . $e->getMessage());
        }
    }

    public function remaining(string $key): int
    {
        try {
            return max(0, $this->limiter()->remaining($key, $this->maxAttempts()));
        } catch (Throwable $e) {
            Log::warning("Login rate limiter remaining failed for key '{$key}'; failing open: " . $e->getMessage());

            return $this->maxAttempts();
        }
    }

    public function availableIn(string $key): int
    {
        try {
            return max(1, $this->limiter()->availableIn($key));
        } catch (Throwable $e) {
            Log::warning("Login rate limiter availableIn failed for key '{$key}'; failing open: " . $e->getMessage());

            return $this->decaySeconds();
        }
    }

    /**
     * @return array<string, string>
     */
    public function headersFor(string $key, bool $limited = false): array
    {
        $headers = [
            'X-RateLimit-Limit' => (string) $this->maxAttempts(),
            'X-RateLimit-Remaining' => $limited ? '0' : (string) $this->remaining($key),
        ];

        if ($limited) {
            $headers['Retry-After'] = (string) $this->availableIn($key);
        }

        return $headers;
    }
}
