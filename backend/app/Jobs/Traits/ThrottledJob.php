<?php

namespace App\Jobs\Traits;

use Illuminate\Support\Facades\Redis;

trait ThrottledJob
{
    /**
     * Maximum number of attempts for this job.
     */
    protected int $throttleMaxAttempts = 3;

    /**
     * Number of seconds to wait before retrying after rate limit.
     */
    protected int $throttleBackoff = 60;

    /**
     * Maximum number of concurrent jobs of this type.
     */
    protected ?int $throttleConcurrency = null;

    /**
     * Rate limit: max jobs per window.
     */
    protected ?int $throttleRate = null;

    /**
     * Rate limit window in seconds.
     */
    protected int $throttleWindow = 60;

    /**
     * Redis key prefix for this job's throttle.
     */
    protected string $throttleKeyPrefix = 'job_throttle';

    /**
     * Check if job should be throttled based on concurrency.
     */
    protected function throttleByConcurrency(): bool
    {
        if ($this->throttleConcurrency === null) {
            return false;
        }

        $key = "{$this->throttleKeyPrefix}:concurrency:" . static::class;
        $current = (int) Redis::get($key);

        if ($current >= $this->throttleConcurrency) {
            return true;
        }

        Redis::incr($key);
        Redis::expire($key, 120);

        return false;
    }

    /**
     * Release concurrency slot when job completes.
     */
    protected function releaseConcurrencySlot(): void
    {
        if ($this->throttleConcurrency === null) {
            return;
        }

        $key = "{$this->throttleKeyPrefix}:concurrency:" . static::class;
        Redis::decr($key);
    }

    /**
     * Check if job should be throttled based on rate.
     */
    protected function throttleByRate(): bool
    {
        if ($this->throttleRate === null) {
            return false;
        }

        $key = "{$this->throttleKeyPrefix}:rate:" . static::class;
        $current = (int) Redis::get($key);

        if ($current >= $this->throttleRate) {
            return true;
        }

        Redis::incr($key);
        Redis::expire($key, $this->throttleWindow);

        return false;
    }

    /**
     * Get the number of seconds to wait before retrying the job.
     */
    public function backoff(): int
    {
        return $this->throttleBackoff;
    }

    /**
     * Get the maximum number of attempts for the job.
     */
    public function tries(): int
    {
        return $this->throttleMaxAttempts;
    }
}
