<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Dashboard\DashboardAnalyticsService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly DashboardAnalyticsService $analytics,
    ) {}

    public function index(Request $request): View
    {
        $admin = $request->user();

        abort_unless($admin instanceof User, 403);

        $filters = $this->analytics->normalizeFilters([
            'class_name' => $request->query('class_name'),
            'juknis_version_id' => $request->query('juknis_version_id'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
        ]);

        $mode = $request->query('mode') === 'historical' ? 'historical' : 'snapshot';

        $hasActiveFilters = $filters['class_name'] !== ''
            || $filters['juknis_version_id'] !== null
            || $filters['date_from'] !== null
            || $filters['date_to'] !== null;

        return view('admin.analytics.index', [
            'filters' => $filters,
            'filterOptions' => $this->analytics->filterOptions(),
            'mode' => $mode,
            'hasActiveFilters' => $hasActiveFilters,
            'periodLabel' => $this->buildPeriodLabel($filters['date_from'], $filters['date_to']),
            'kpis' => $this->analytics->summaryKpis($filters),
            'snapshot' => $this->analytics->currentSnapshot($filters),
            'history' => $this->analytics->historicalProgress($filters),
            'queue' => $this->analytics->queueAttention(),
            'storage' => $this->analytics->storageSummary(),
        ]);
    }

    private function buildPeriodLabel(?string $dateFrom, ?string $dateTo): string
    {
        if ($dateFrom !== null && $dateTo !== null) {
            return $this->formatWibDate($dateFrom).' – '.$this->formatWibDate($dateTo).' WIB';
        }

        if ($dateFrom !== null) {
            return 'Sejak '.$this->formatWibDate($dateFrom).' WIB';
        }

        if ($dateTo !== null) {
            return 'Hingga '.$this->formatWibDate($dateTo).' WIB';
        }

        return 'Semua periode';
    }

    private function formatWibDate(string $date): string
    {
        return Carbon::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta')
            ->translatedFormat('d M Y');
    }
}