<?php

namespace App\Http\Controllers;

use App\Services\AlertService;
use App\Services\DashboardService;
use App\Services\WeekService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard, AlertService $alerts, WeekService $weeks)
    {
        $week = $this->week($request);
        $period = $request->query('periode') === 'last' ? 'last' : 'cur';
        $last = $weeks->lastClosed();

        $data = match (true) {
            $period === 'last' && $last !== null => $dashboard->period($last, false),
            $week !== null => $dashboard->period($week, ! $week->isClosed()),
            default => null,
        };

        return Inertia::render('Dashboard', [
            'period' => $period,
            'hasLastClosed' => $last !== null,
            'data' => $data,
            'trend' => $dashboard->trend(),
            'alerts' => $alerts->alerts($week),
            'actions' => $alerts->pendingActions($request->user()),
        ]);
    }
}
