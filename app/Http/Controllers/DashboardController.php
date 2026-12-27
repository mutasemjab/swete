<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Project;
use App\Models\ProjectItemAssignment;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    public function index()
    {
        // Same rationale as the login redirect in AuthController — this role's entire
        // experience is the standalone mobile portal, never the normal dashboard.
        if (auth()->user()->hasRole('maintenance_technician')) {
            return redirect()->route('maintenance-visits.mobile.create');
        }

        $modules = collect(config('modules'))
            ->filter(fn ($mod) => $this->canSeeModule($mod))
            ->all();

        // The signed-in employee's open appointments: overdue, today, and the coming week.
        $myAppointments = Appointment::with(['type', 'customer'])
            ->assignedTo(auth()->id())
            ->open()
            ->whereDate('appointment_date', '<=', today()->addDays(7))
            ->orderBy('appointment_date')
            ->get();

        // Price-quote line items assigned to this employee, not yet checked off.
        $myAssignedItems = ProjectItemAssignment::with(['project', 'item.material'])
            ->where('assigned_to', auth()->id())
            ->where('is_done', false)
            ->latest()
            ->get();

        // Projects this employee manages, still open (under review or active).
        $myManagedProjects = Project::where('manager_id', auth()->id())
            ->whereIn('status', ['under_review', 'active'])
            ->where('is_current', true)
            ->latest()
            ->get();

        // Personalized by the user's own permissions — never let a mobile browser serve a stale
        // cached copy after a permission grant or new module ships. See AuthController::showLogin().
        return response()->view('dashboard.index', compact('modules', 'myAppointments', 'myAssignedItems', 'myManagedProjects'))
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * A module's tile shows if the user holds its base permission, OR any permission on one of
     * its own nested nav items that shares the module's permission namespace (e.g. "settings.*")
     * — otherwise granting someone a single narrow module permission (without also granting the
     * base one) would leave the module undiscoverable. Namespace-matching excludes nav items that
     * reuse a generic, cross-module permission (e.g. "clients.extra_fields.view", which also gates
     * an item nested inside the unrelated Tenders module) from counting as access to that module.
     */
    private function canSeeModule(array $mod): bool
    {
        if (! isset($mod['permission'])) {
            return true;
        }

        if (auth()->user()->can($mod['permission'])) {
            return true;
        }

        $namespace = Str::before($mod['permission'], '.');

        return collect($mod['sections'] ?? [])
            ->flatMap(fn ($section) => $section['items'] ?? [])
            ->pluck('permission')
            ->filter(fn ($permission) => $permission && Str::before($permission, '.') === $namespace)
            ->contains(fn ($permission) => auth()->user()->can($permission));
    }
}
