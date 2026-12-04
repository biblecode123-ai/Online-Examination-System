<?php

namespace App\Jobs\Affiliate;

use App\Services\Affiliate\EngagementService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class AggregateDailyEngagement implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 600;

    protected ?string $date;

    public function __construct(?string $date = null)
    {
        $this->date = $date;
    }

    public function handle(EngagementService $engagementService): void
    {
        $date = $this->date ? Carbon::parse($this->date) : null;

        Log::info('Aggregating daily engagement', ['date' => $date?->toDateString() ?? 'yesterday']);

        $results = $engagementService->aggregateDaily($date);

        Log::info('Daily engagement aggregation completed', $results);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Daily engagement aggregation failed', [
            'date' => $this->date,
            'error' => $e->getMessage(),
        ]);
    }
}
