<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\ModuleController;
use App\Models\MaintenanceVisit;
use App\Models\MaintenanceVisitType;
use App\Support\BackNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class MaintenanceVisitController extends ModuleController
{
    protected string $module = 'maintenance';

    public function index(Request $request)
    {
        $query = MaintenanceVisit::with(['customer', 'technician', 'visitTypes', 'visitType']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        $visits     = $query->latest()->paginate(20)->withQueryString();
        $visitTypes = MaintenanceVisitType::where('status', true)->orderBy('name')->get();

        return $this->moduleView('maintenance.visits.index', compact('visits', 'visitTypes'));
    }

    public function show(MaintenanceVisit $maintenanceVisit)
    {
        $maintenanceVisit->load(['customer', 'technician', 'maintenanceRequest', 'visitTypes', 'visitType', 'classifiedBy', 'reports.fields', 'reports.materials.material']);
        $visitTypes = MaintenanceVisitType::where('status', true)->orderBy('name')->get();
        $backUrl = BackNavigation::url();

        return $this->moduleView('maintenance.visits.show', ['visit' => $maintenanceVisit, 'visitTypes' => $visitTypes, 'backUrl' => $backUrl]);
    }

    public function classify(Request $request, MaintenanceVisit $maintenanceVisit)
    {
        abort_unless($request->user()->is_maintenance_manager, 403);
        abort_unless($maintenanceVisit->isSigned(), 422);

        $validated = $request->validate([
            'visit_type_ids' => ['required', 'array', 'min:1'],
            'visit_type_ids.*' => ['required', 'integer', 'distinct', Rule::exists('maintenance_visit_types', 'id')->where('status', true)],
            'note'          => ['nullable', 'string', 'max:1000'],
        ]);

        $types = MaintenanceVisitType::whereIn('id', $validated['visit_type_ids'])->get();

        if ($types->contains('requires_note', true) && blank($validated['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => __('maintenance.visit_classification_note_required')]);
        }

        DB::transaction(function () use ($maintenanceVisit, $types, $validated, $request) {
            $visit = MaintenanceVisit::whereKey($maintenanceVisit->id)->lockForUpdate()->firstOrFail();
            abort_unless($visit->isSigned(), 422);
            $visit->classify($types, $validated['note'] ?? null, $request->user());
        });

        return redirect()->route('maintenance-visits.index')
            ->with('success', __('maintenance.visit_classified'));
    }
}
