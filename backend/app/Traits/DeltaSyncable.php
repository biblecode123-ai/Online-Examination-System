<?php

namespace App\Traits;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * DeltaSyncable Trait
 *
 * Provides delta synchronization functionality for models.
 * This trait enables efficient mobile API synchronization by returning
 * only records that have been created, updated, or deleted since the last sync.
 *
 * Usage:
 * 1. Add SoftDeletes to your model
 * 2. Use this trait in your model
 * 3. Implement the syncColumns() method to define which columns to return
 *
 * @property string $table Database table name
 * @property string $primaryKey Primary key column
 * @property array $syncColumns Columns to return during sync
 */
trait DeltaSyncable
{
    /**
     * Boot the trait.
     * Sets up event listeners for tracking deleted records.
     */
    public static function bootDeltaSyncable(): void
    {
        // Track deletions in a separate table for delta sync
        static::deleted(function ($model) {
            $model->trackDeletion();
        });
    }

    /**
     * Track soft deletions for delta sync.
     * Stores deleted record IDs in the delta_sync_tracking table.
     */
    public function trackDeletion(): void
    {
        try {
            DB::table('delta_sync_tracking')->insert([
                'model_type' => static::class,
                'model_id' => $this->getKey(),
                'deleted_at' => now(),
                'created_at' => now(),
            ]);
        } catch (\Exception $e) {
            // Silently fail if table doesn't exist
        }
    }

    /**
     * Get the columns to sync for this model.
     * Override this method in your model to specify which columns to return.
     */
    public function getSyncColumns(): array
    {
        // Default: return all fillable columns plus timestamps
        return array_merge($this->fillable ?? [], ['id', 'created_at', 'updated_at']);
    }

    /**
     * Perform delta sync query.
     * Returns created, updated, and deleted records since last sync.
     *
     * @param  Carbon|string  $lastSync The timestamp of the last sync
     * @param  int|null  $limit Maximum number of records to return per category
     * @return array ['created' => [], 'updated' => [], 'deleted' => []]
     */
    public function deltaSync($lastSync, ?int $limit = 1000): array
    {
        $lastSyncTime = $lastSync instanceof Carbon
            ? $lastSync
            : Carbon::parse($lastSync);

        return [
            'created' => $this->getCreatedRecords($lastSyncTime, $limit),
            'updated' => $this->getUpdatedRecords($lastSyncTime, $limit),
            'deleted' => $this->getDeletedRecords($lastSyncTime, $limit),
        ];
    }

    /**
     * Get records created since last sync.
     */
    public function getCreatedRecords(Carbon $lastSyncTime, ?int $limit = null): array
    {
        $query = $this->where('created_at', '>', $lastSyncTime)
            ->orderBy('created_at', 'asc');

        if ($limit) {
            $query->limit($limit);
        }

        return $this->formatSyncResults($query->get());
    }

    /**
     * Get records updated since last sync (excluding newly created).
     */
    public function getUpdatedRecords(Carbon $lastSyncTime, ?int $limit = null): array
    {
        $query = $this->where('updated_at', '>', $lastSyncTime)
            ->where('created_at', '<=', $lastSyncTime)
            ->orderBy('updated_at', 'asc');

        if ($limit) {
            $query->limit($limit);
        }

        return $this->formatSyncResults($query->get());
    }

    /**
     * Get records deleted since last sync.
     */
    public function getDeletedRecords(Carbon $lastSyncTime, ?int $limit = null): array
    {
        try {
            $query = DB::table('delta_sync_tracking')
                ->where('model_type', static::class)
                ->where('deleted_at', '>', $lastSyncTime)
                ->orderBy('deleted_at', 'asc');

            if ($limit) {
                $query->limit($limit);
            }

            return $query->pluck('model_id')->toArray();
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Format query results for sync response.
     * Only includes the columns specified in getSyncColumns().
     *
     * @param  \Illuminate\Database\Eloquent\Collection  $results
     */
    protected function formatSyncResults($results): array
    {
        $columns = $this->getSyncColumns();

        return $results->map(function ($model) use ($columns) {
            $data = [];
            foreach ($columns as $column) {
                if ($model->getAttribute($column) instanceof Carbon) {
                    $data[$column] = $model->getAttribute($column)->toIso8601String();
                } else {
                    $data[$column] = $model->getAttribute($column);
                }
            }

            return $data;
        })->toArray();
    }

    /**
     * Scope to filter records by sync time.
     */
    public function scopeSince(Builder $query, Carbon $lastSyncTime): Builder
    {
        return $query->where(function ($q) use ($lastSyncTime) {
            $q->where('created_at', '>', $lastSyncTime)
              ->orWhere('updated_at', '>', $lastSyncTime);
        });
    }

    /**
     * Get total count of records changed since last sync.
     * Useful for pagination or sync status.
     *
     * @return array ['created' => int, 'updated' => int, 'deleted' => int]
     */
    public function getSyncCounts(Carbon $lastSyncTime): array
    {
        return [
            'created' => $this->where('created_at', '>', $lastSyncTime)->count(),
            'updated' => $this->where('updated_at', '>', $lastSyncTime)
                ->where('created_at', '<=', $lastSyncTime)->count(),
            'deleted' => $this->getDeletedRecords($lastSyncTime),
        ];
    }
}
