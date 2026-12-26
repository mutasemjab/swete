<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\ModuleController;
use App\Models\MaintenanceReportRequestedMaterialApprover;
use App\Models\User;
use Illuminate\Http\Request;

class MaintenanceReportRequestedMaterialApproverController extends ModuleController
{
    protected string $module = 'settings';

    public function index()
    {
        $users              = User::where('status', true)->orderBy('name')->get();
        $currentApproverIds = MaintenanceReportRequestedMaterialApprover::pluck('user_id');

        return $this->moduleView('settings.maintenance-report-requested-material-approvers.index', compact('users', 'currentApproverIds'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'approver_ids'   => ['array'],
            'approver_ids.*' => ['exists:users,id'],
        ]);

        MaintenanceReportRequestedMaterialApprover::query()->delete();

        foreach ($validated['approver_ids'] ?? [] as $userId) {
            MaintenanceReportRequestedMaterialApprover::create(['user_id' => $userId]);
        }

        return redirect()->route('settings.maintenance-report-requested-material-approvers.index')
            ->with('success', __('settings.maintenance_report_requested_material_approvers_saved'));
    }
}
