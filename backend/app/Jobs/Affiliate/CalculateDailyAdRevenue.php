<?php

namespace App\Jobs\Affiliate;

use App\Services\Affiliate\RevenueCalculatorService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CalculateDailyAdRevenue implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 600;

    protected ?string $date;

    public function __construct(?string $date = null)
    {
        $this->date = $date;
    }

    public function handle(RevenueCalculatorService $calculator): void
    {
        $date = $this->date ? Carbon::parse($this->date) : null;

        Log::info('Calculating daily ad revenue', ['date' => $date?->toDateString() ?? 'yesterday']);

        $results = $calculator->calculateDaily($date);

        Log::info('Daily ad revenue calculation completed', $results);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Daily ad revenue calculation failed', [
            'date' => $this->date,
            'error' => $e->getMessage(),
        ]);
    }
}
