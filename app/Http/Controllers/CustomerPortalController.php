<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceContract;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceVisit;
use App\Support\FileStorage;
use Illuminate\Http\Request;

class CustomerPortalController extends Controller
{
    public function dashboard()
    {
        $customer = auth('customer')->user();

        $contracts         = $customer->maintenanceContracts()->with('payments', 'scheduledVisits.actualVisit', 'scheduledVisits.unit')->orderByDesc('signed_date')->get();
        $equipmentUnits    = $customer->equipmentUnits()->with('category', 'subtype', 'model')->where('is_active', true)->orderBy('name')->get();
        $maintenanceRequests = $customer->maintenanceRequests()->latest()->get();
        $visitsAwaitingReview = $customer->maintenanceVisits()->where('status', 'submitted_to_customer')->latest()->get();
        $pastVisits         = $customer->maintenanceVisits()->whereIn('status', ['customer_signed', 'closed'])->latest()->get();

        // Earliest not-yet-realized scheduled visit across every contract — shown right on the
        // dashboard so the customer doesn't have to open each contract to find it.
        $nextScheduledVisit = $contracts->flatMap->scheduledVisits
            ->filter(fn ($visit) => ! $visit->isOverdue() && ! $visit->actualVisit)
            ->sortBy('scheduled_date')
            ->first();

        return view('customer-portal.dashboard', compact('customer', 'contracts', 'equipmentUnits', 'maintenanceRequests', 'visitsAwaitingReview', 'pastVisits', 'nextScheduledVisit'));
    }

    public function showContract(MaintenanceContract $maintenanceContract)
    {
        abort_unless($maintenanceContract->customer_id === auth('customer')->id(), 404);

        $maintenanceContract->load(['payments', 'scheduledVisits']);

        return view('customer-portal.contracts.show', ['contract' => $maintenanceContract]);
    }

    public function createRequest()
    {
        return view('customer-portal.maintenance-requests.create');
    }

    public function storeRequest(Request $request)
    {
        $validated = $request->validate([
            'description'    => ['required', 'string'],
            'preferred_date' => ['nullable', 'date'],
            'photo'          => ['nullable', 'image', 'max:4096'],
        ]);

        MaintenanceRequest::create([
            'description'    => $validated['description'],
            'preferred_date' => $validated['preferred_date'] ?? null,
            'photo_path'     => $request->hasFile('photo') ? FileStorage::store($request->file('photo'), 'maintenance-requests') : null,
            'customer_id'    => auth('customer')->id(),
            'status'         => 'pending',
        ]);

        return redirect()->route('customer-portal.dashboard')
            ->with('success', __('customer_portal.request_submitted'));
    }

    public function showVisit(MaintenanceVisit $maintenanceVisit)
    {
        abort_unless($maintenanceVisit->customer_id === auth('customer')->id(), 404);
        abort_unless(in_array($maintenanceVisit->status, ['submitted_to_customer', 'customer_signed', 'closed'], true), 404);

        $maintenanceVisit->load(['reports.fields', 'reports.materials.material', 'technician']);

        return view('customer-portal.visits.show', ['visit' => $maintenanceVisit]);
    }

    public function signVisit(Request $request, MaintenanceVisit $maintenanceVisit)
    {
        abort_unless($maintenanceVisit->customer_id === auth('customer')->id(), 404);
        abort_unless($maintenanceVisit->isSubmitted(), 403);

        $validated = $request->validate([
            'signature' => ['required', 'image', 'max:2048'],
        ]);

        $maintenanceVisit->sign(FileStorage::store($validated['signature'], 'maintenance-visit-signatures'));

        return redirect()->route('customer-portal.visits.show', $maintenanceVisit)
            ->with('success', __('customer_portal.visit_signed'));
    }
}
