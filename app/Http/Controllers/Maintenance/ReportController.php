<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Maintenance\Concerns\ManagesMaintenanceReportFields;
use App\Http\Controllers\ModuleController;
use App\Models\Customer;
use App\Models\EquipmentUnit;
use App\Models\Material;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceReportTemplate;
use App\Models\MaterialStock;
use App\Models\User;
use App\Support\BackNavigation;
use App\Support\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Support\MaintenanceFeatures;
use App\Support\MaintenanceReportPdf;
use Illuminate\Validation\ValidationException;

class ReportController extends ModuleController
{
    use ManagesMaintenanceReportFields;

    protected string $module = 'maintenance';

    public function index(Request $request)
    {
        $query = MaintenanceReport::with(['customer', 'material', 'creator']);

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        if ($request->filled('template_id')) {
            $query->where('template_id', $request->input('template_id'));
        }

        if ($request->filled('number')) {
            $query->where('number', 'like', '%'.$request->input('number').'%');
        }

        if ($request->filled('technician_id')) {
            $query->where('created_by', $request->input('technician_id'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->input('date_to'));
        }

        $reports   = $query->latest()->paginate(20)->withQueryString();
        $customers    = Customer::where('status', true)->orderBy('name')->get();
        $templates    = MaintenanceReportTemplate::orderBy('name')->get();
        $technicians  = User::role('maintenance_technician')->orderBy('name')->get();

        return $this->moduleView('maintenance.reports.index', compact('reports', 'customers', 'templates', 'technicians'));
    }

    public function create()
    {
        return $this->moduleView('maintenance.reports.create', [
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'template_id' => ['required', 'exists:maintenance_report_templates,id'],
            'customer_id' => ['required', 'exists:customers,id'],
            'equipment_unit_id' => ['nullable', 'exists:equipment_units,id'],
            'coverage_type' => ['nullable', 'in:'.implode(',', EquipmentUnit::COVERAGE_TYPES)],
            'date'        => ['required', 'date'],
            'problem'     => ['nullable', 'string'],
            'solution'    => ['nullable', 'string'],
            'notes'       => ['nullable', 'string'],
            'materials'                 => ['nullable', 'array'],
            'materials.*.material_id'   => ['required', 'exists:materials,id'],
            'materials.*.quantity'      => ['required', 'numeric', 'min:0.001'],
            'requested_materials'               => ['nullable', 'array'],
            'requested_materials.*.material_id' => ['required', 'exists:materials,id'],
            'requested_materials.*.quantity'    => ['required', 'numeric', 'min:0.001'],
            'creator_signature'  => ['required', 'image', 'max:2048'],
            'customer_signature' => ['nullable', 'image', 'max:2048'],
        ]);

        $template = MaintenanceReportTemplate::with('fields')->findOrFail($validated['template_id']);
        $this->validateReportCustomer((int) $validated['customer_id'], $validated['equipment_unit_id'] ?? null);
        $this->validateImageAnswers($request, $template->fields);

        $report = DB::transaction(function () use ($template, $validated, $request) {
            $definition = $template->formDefinition();
            $report = MaintenanceReport::create(($definition ? ['form_definition' => $definition] : []) + [
                'number'        => MaintenanceReport::nextNumber(),
                'template_id'   => $template->id,
                'template_name' => $template->name,
                'material_id'   => $template->material_id,
                'equipment_unit_id' => $validated['equipment_unit_id'] ?? null,
                'coverage_type' => $validated['coverage_type'] ?? null,
                'customer_id'   => $validated['customer_id'],
                'date'          => $validated['date'],
                'problem'       => $validated['problem'] ?? null,
                'solution'      => $validated['solution'] ?? null,
                'notes'         => $validated['notes'] ?? null,
                'materials_approval_status' => 'none',
                'requested_materials_approval_status' => 'none',
                'created_by'    => $request->user()->id,
                'creator_signature_path'  => FileStorage::store($request->file('creator_signature'), 'maintenance-report-signatures'),
                'customer_signature_path' => $request->hasFile('customer_signature') ? FileStorage::store($request->file('customer_signature'), 'maintenance-report-signatures') : null,
            ]);

            if ($definition) $this->snapshotEquipmentForm($request, $report, $definition);
            else $this->snapshotFields($request, $report, $template->fields);
            $this->snapshotReadingUnits($request, $report);
            $this->syncMaterials($report, $validated['materials'] ?? []);
            $this->syncRequestedMaterials($report, $validated['requested_materials'] ?? []);

            // The maintenance manager filling a report directly from the system is already the
            // final reviewer — skip the foreman/engineer content review queue entirely.
            if ($request->user()->is_maintenance_manager) {
                $report->approveContent($request->user());
            }

            return $report;
        });

        return redirect()->route('maintenance-reports.show', [$report, 'back' => $request->input('back')])->with('success', __('maintenance.report_added'));
    }

    public function show(Request $request, MaintenanceReport $maintenanceReport)
    {
        $maintenanceReport->load(['customer', 'material', 'equipmentUnit', 'template', 'creator', 'fields', 'materials.material', 'materialApprovals.user', 'issueVoucher', 'requestedMaterials.material', 'requestedMaterialApprovals.user', 'requestedMaterialsTransferVoucher', 'priceQuote', 'comments.user', 'visit']);

        $backUrl = BackNavigation::url();
        $superheatCircuits = \App\Support\Superheat::circuitsForReport($maintenanceReport);

        return $this->moduleView('maintenance.reports.show', ['report' => $maintenanceReport, 'backUrl' => $backUrl, 'superheatCircuits' => $superheatCircuits]);
    }

    public function edit(Request $request, MaintenanceReport $maintenanceReport)
    {
        abort_unless($maintenanceReport->canEditContent($request->user()), 403);

        $maintenanceReport->load('fields', 'materials.material', 'requestedMaterials.material');

        $backUrl = BackNavigation::url([$maintenanceReport], 'maintenance-reports.show');

        return $this->moduleView('maintenance.reports.edit', [
            'report'    => $maintenanceReport,
            'customers' => Customer::where('status', true)->orderBy('name')->get(),
            'materials' => Material::confirmed()->where('status', true)->orderBy('name')->get(),
            'materialStock' => $this->materialStock(),
            'backUrl'   => $backUrl,
        ]);
    }

    public function update(Request $request, MaintenanceReport $maintenanceReport)
    {
        abort_unless($maintenanceReport->canEditContent($request->user()), 403);

        $validated = $request->validate([
            'coverage_type' => ['nullable', 'in:'.implode(',', EquipmentUnit::COVERAGE_TYPES)],
            'customer_id' => ['required', 'exists:customers,id'],
            'date'        => ['required', 'date'],
            'problem'     => ['nullable', 'string'],
            'solution'    => ['nullable', 'string'],
            'notes'       => ['nullable', 'string'],
            'materials'                 => ['nullable', 'array'],
            'materials.*.material_id'   => ['required', 'exists:materials,id'],
            'materials.*.quantity'      => ['required', 'numeric', 'min:0.001'],
            'requested_materials'               => ['nullable', 'array'],
            'requested_materials.*.material_id' => ['required', 'exists:materials,id'],
            'requested_materials.*.quantity'    => ['required', 'numeric', 'min:0.001'],
        ]);

        $this->validateImageAnswers($request, $maintenanceReport->fields, true);
        $this->validateReportCustomer((int) $validated['customer_id'], $maintenanceReport->equipment_unit_id, $maintenanceReport->visit?->customer_id);

        DB::transaction(function () use ($request, $maintenanceReport, $validated) {
            $maintenanceReport = MaintenanceReport::whereKey($maintenanceReport->id)->lockForUpdate()->firstOrFail();
            abort_unless($maintenanceReport->canEditContent($request->user()), 403);
            $maintenanceReport->update([
                'coverage_type' => array_key_exists('coverage_type', $validated) ? $validated['coverage_type'] : $maintenanceReport->coverage_type,
                'customer_id' => $validated['customer_id'],
                'date'        => $validated['date'],
                'problem'     => $validated['problem'] ?? null,
                'solution'    => $validated['solution'] ?? null,
                'notes'       => $validated['notes'] ?? null,
            ]);

            // The report's OWN fields (its permanent snapshot) — only the answers can change here, never
            // the question/type/options, which stay frozen from the moment the report was first filled.
            foreach ($maintenanceReport->fields as $field) {
                $answer = $field->type === 'images'
                    ? $this->storeImageAnswer($request, "answers.{$field->id}", $field->answer)
                    : $this->normalizeAnswer($field->type, $field->options ?? [], $request->input("answers.{$field->id}"), "answers.{$field->id}");

                $field->update(['answer' => $answer]);
            }

            // Materials-used can only be freely edited before it's been sent for approval — once it has,
            // changing the lines here would silently invalidate a decision the approvers already made.
            if ($maintenanceReport->materials_approval_status === 'none') {
                $this->syncMaterials($maintenanceReport, $validated['materials'] ?? []);
            }

            if ($maintenanceReport->requested_materials_approval_status === 'none') {
                $this->syncRequestedMaterials($maintenanceReport, $validated['requested_materials'] ?? []);
            }
        });

        return redirect()->route('maintenance-reports.show', [$maintenanceReport, 'back' => $request->input('back')])
            ->with('success', __('maintenance.report_updated'));
    }

    public function destroy(MaintenanceReport $maintenanceReport)
    {
        abort_if($maintenanceReport->isContentApproved(), 403);

        $maintenanceReport->delete();

        return redirect()->route('maintenance-reports.index')
            ->with('success', __('maintenance.report_deleted'));
    }

    private function validateReportCustomer(int $customerId, ?int $unitId, ?int $visitCustomerId = null): void
    {
        if (($unitId && ! EquipmentUnit::whereKey($unitId)->where('customer_id', $customerId)->exists())
            || ($visitCustomerId && $visitCustomerId !== $customerId)) {
            throw ValidationException::withMessages(['customer_id' => __('maintenance.report_customer_equipment_mismatch')]);
        }
    }

    /** Approve/reject this report's materials-used list, as the current user, if they have a still-pending decision row. */
    public function approveMaterials(Request $request, MaintenanceReport $maintenanceReport)
    {
        $maintenanceReport->recordMaterialDecision($request->user(), 'approved');

        return back()->with('success', __('maintenance.material_decision_recorded'));
    }

    public function rejectMaterials(Request $request, MaintenanceReport $maintenanceReport)
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $maintenanceReport->recordMaterialDecision($request->user(), 'rejected', $validated['note'] ?? null);

        return back()->with('success', __('maintenance.material_decision_recorded'));
    }

    /** Approve/reject this report's requested-materials list (the separate release gate — see item 9/10). */
    public function approveRequestedMaterials(Request $request, MaintenanceReport $maintenanceReport)
    {
        $maintenanceReport->recordRequestedMaterialDecision($request->user(), 'approved');

        return back()->with('success', __('maintenance.material_decision_recorded'));
    }

    public function rejectRequestedMaterials(Request $request, MaintenanceReport $maintenanceReport)
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $maintenanceReport->recordRequestedMaterialDecision($request->user(), 'rejected', $validated['note'] ?? null);

        return back()->with('success', __('maintenance.material_decision_recorded'));
    }

    /** The foreman's step: corrects, optionally leaves a note for the engineer, sends it on. */
    public function sendToEngineer(Request $request, MaintenanceReport $maintenanceReport)
    {
        abort_unless($maintenanceReport->content_status === 'received', 404);

        $validated = $request->validate(['foreman_note' => ['nullable', 'string', 'max:2000']]);

        $maintenanceReport->sendToEngineer($request->user(), $validated['foreman_note'] ?? null);

        return back()->with('success', __('maintenance.report_sent_to_engineer'));
    }

    /** The engineer's step: approves — locking the report as a permanent, PDF-exportable record. */
    public function approveContent(Request $request, MaintenanceReport $maintenanceReport)
    {
        abort_unless($maintenanceReport->content_status === 'engineer', 404);

        $maintenanceReport->approveContent($request->user());

        if (MaintenanceFeatures::ready()) {
            $path = 'maintenance-approved/'.$maintenanceReport->id.'.pdf';
            if (! Storage::disk('maintenance_private')->put($path, app(MaintenanceReportPdf::class)->approved($maintenanceReport))) {
                throw new \RuntimeException('Could not save approved PDF.');
            }
            $maintenanceReport->update(['approved_pdf_path' => $path]);
        }

        return back()->with('success', __('maintenance.report_approved_content'));
    }

    /** A print-friendly, browser-printable export — only once the report is actually approved. */
    public function print(MaintenanceReport $maintenanceReport)
    {
        abort_unless($maintenanceReport->isContentApproved(), 403);

        $maintenanceReport->load(['customer', 'material', 'template', 'creator', 'fields', 'materials.material', 'approver', 'foremanReviewer']);

        return view('maintenance.reports.print', ['report' => $maintenanceReport]);
    }

    public function pdf(MaintenanceReport $maintenanceReport)
    {
        abort_unless($maintenanceReport->isContentApproved() && $maintenanceReport->approved_pdf_path, 404);

        return Storage::disk('maintenance_private')->download($maintenanceReport->approved_pdf_path, $maintenanceReport->number.'.pdf');
    }

    /** Keyword search across every report's "problem" field, to find how a similar issue was solved before. */
    public function search(Request $request)
    {
        $reports = collect();

        if ($request->filled('q')) {
            $reports = MaintenanceReport::with(['customer', 'material'])
                ->where('problem', 'like', '%' . $request->input('q') . '%')
                ->latest()
                ->paginate(20)
                ->withQueryString();
        }

        return $this->moduleView('maintenance.reports.search', compact('reports'));
    }

    /** Hands this report's context (customer + materials used) to a brand-new Price Quote. */
    public function convertToQuote(MaintenanceReport $maintenanceReport)
    {
        // This redirect is itself an extra hop between the report's Show page and the quote's
        // Create page — without forwarding `back` explicitly, url()->previous() on the Create page
        // would resolve to THIS route's own URL instead of the report, same class of bug as the
        // create->store->show hop this mechanism exists to fix (see BackNavigation).
        return redirect()->route('price-quotes.create', [
            'report_id' => $maintenanceReport->id,
            'back'      => BackNavigation::url(),
        ]);
    }

    private function formOptions(): array
    {
        return [
            'templates' => MaintenanceReportTemplate::where('status', true)->with('material')->with('fields')->orderBy('name')->get(),
            'customers' => Customer::where('status', true)->orderBy('name')->get(),
            'materials' => Material::confirmed()->where('status', true)->orderBy('name')->get(),
            'materialStock' => $this->materialStock(),
            'equipmentUnits' => EquipmentUnit::where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_en', 'customer_id']),
        ];
    }

    private function materialStock()
    {
        return MaterialStock::selectRaw('material_id, SUM(quantity) as qty')
            ->groupBy('material_id')
            ->pluck('qty', 'material_id');
    }

}
