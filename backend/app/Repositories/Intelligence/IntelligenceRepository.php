<?php

namespace App\Repositories\Intelligence;

use App\Models\Intelligence\IntelligenceReport;
use App\Models\Intelligence\IntelligenceAlert;
use Illuminate\Support\Collection;

class IntelligenceRepository
{
    public function getDashboardData(): array
    {
        return [
            'total_reports' => IntelligenceReport::count(),
            'total_alerts' => IntelligenceAlert::where('is_resolved', false)->count(),
            'recent_reports' => IntelligenceReport::latest()->take(5)->get(),
            'recent_alerts' => IntelligenceAlert::latest()->take(5)->get(),
        ];
    }

    public function getReports(): Collection
    {
        return IntelligenceReport::latest()->get();
    }

    public function getAlerts(): Collection
    {
        return IntelligenceAlert::latest()->get();
    }
}
