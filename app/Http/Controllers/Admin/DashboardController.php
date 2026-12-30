<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Dashboard\DashboardAnalyticsService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardAnalyticsService $analytics,
    ) {}

    public function index(Request $request): View
    {
        $admin = $request->user();

        abort_unless($admin instanceof User, 403);

        return view('admin.dashboard', [
            'kpis' => $this->analytics->summaryKpis(),
            'snapshot' => $this->analytics->currentSnapshot(),
            'queue' => $this->analytics->queueAttention(),
            'storage' => $this->analytics->storageSummary(),
            'activeJuknis' => $this->analytics->activeJuknisSummary(),
            'recentSubmissions' => $this->analytics->recentSubmissions(6),
            'recentNotifications' => $this->analytics->recentNotifications($admin, 6),
        ]);
    }
}