<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\ModuleController;
use App\Models\MaintenanceReport;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PerformanceReportController extends ModuleController
{
    protected string $module = 'maintenance';

    /** Per-technician activity for a date range — customers visited and reports filled. */
    public function index(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfWeek();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfWeek();

        $reports = MaintenanceReport::whereBetween('date', [$from, $to])->get(['id', 'created_by', 'customer_id', 'visit_id']);

        $rows = $reports->groupBy('created_by')->map(fn ($group, $technicianId) => [
            'technician' => $group->first()->created_by,
            'customers_visited' => $group->pluck('customer_id')->unique()->count(),
            'visits_count' => $group->pluck('visit_id')->filter()->unique()->count(),
            'reports_count' => $group->count(),
        ])->values();

        $technicians = User::whereIn('id', $rows->pluck('technician'))->get()->keyBy('id');
        $rows = $rows->map(fn ($row) => [...$row, 'technician' => $technicians[$row['technician']] ?? null])
            ->sortByDesc('reports_count')->values();

        return $this->moduleView('maintenance.performance-report.index', compact('rows', 'from', 'to'));
    }
}
