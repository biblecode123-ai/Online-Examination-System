<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * JobHelper - Reusable queue job dispatching
 *
 * Provides methods for dispatching background jobs
 * with consistent configuration.
 */
class JobHelper
{
    /**
     * Default queue name
     */
    const DEFAULT_QUEUE = 'default';

    /**
     * High priority queue
     */
    const QUEUE_HIGH = 'high';

    /**
     * Low priority queue
     */
    const QUEUE_LOW = 'low';

    /**
     * Email queue
     */
    const QUEUE_EMAILS = 'emails';

    /**
     * Process video queue
     */
    const QUEUE_VIDEOS = 'videos';

    /**
     * Dispatch a job to a specific queue
     *
     * @param  mixed  $job Job instance or class name
     * @param  string  $queue Queue name
     * @param  int  $delay Delay in seconds
     * @return mixed
     */
    public static function dispatch($job, string $queue = self::DEFAULT_QUEUE, int $delay = 0)
    {
        try {
            $job = is_string($job) ? new $job() : $job;

            if ($delay > 0) {
                return $job->delay($delay)->onQueue($queue);
            }

            return $job->onQueue($queue);
        } catch (\Exception $e) {
            Log::error('Job dispatch failed', [
                'job' => is_object($job) ? get_class($job) : $job,
                'queue' => $queue,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Dispatch a job to the high priority queue
     *
     * @param  mixed  $job Job instance or class name
     * @param  int  $delay Delay in seconds
     * @return mixed
     */
    public static function dispatchHigh($job, int $delay = 0)
    {
        return self::dispatch($job, self::QUEUE_HIGH, $delay);
    }

    /**
     * Dispatch a job to the low priority queue
     *
     * @param  mixed  $job Job instance or class name
     * @param  int  $delay Delay in seconds
     * @return mixed
     */
    public static function dispatchLow($job, int $delay = 0)
    {
        return self::dispatch($job, self::QUEUE_LOW, $delay);
    }

    /**
     * Dispatch an email job
     *
     * @param  mixed  $job Job instance or class name
     * @param  int  $delay Delay in seconds
     * @return mixed
     */
    public static function dispatchEmail($job, int $delay = 0)
    {
        return self::dispatch($job, self::QUEUE_EMAILS, $delay);
    }

    /**
     * Dispatch a video processing job
     *
     * @param  mixed  $job Job instance or class name
     * @param  int  $delay Delay in seconds
     * @return mixed
     */
    public static function dispatchVideo($job, int $delay = 0)
    {
        return self::dispatch($job, self::QUEUE_VIDEOS, $delay);
    }

    /**
     * Dispatch a job synchronously (immediate execution)
     *
     * @param  mixed  $job Job instance or class name
     * @return mixed
     */
    public static function dispatchSync($job)
    {
        return $job instanceof \Illuminate\Contracts\Bus\Dispatcher
            ? $job
            : dispatch($job);
    }

    /**
     * Check if a specific queue is running/available
     *
     * @param  string  $queue Queue name
     */
    public static function isQueueAvailable(string $queue = self::DEFAULT_QUEUE): bool
    {
        try {
            $size = Queue::size($queue);

            return true; // Queue is available regardless of size
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get the size of a queue
     *
     * @param  string  $queue Queue name
     */
    public static function getQueueSize(string $queue = self::DEFAULT_QUEUE): int
    {
        try {
            return Queue::size($queue);
        } catch (\Exception $e) {
            return 0;
        }
    }
}
