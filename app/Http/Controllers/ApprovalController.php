<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\MaintenanceReportMaterialApproval;
use App\Models\MaintenanceReportRequestedMaterialApproval;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceVisit;
use App\Models\PurchaseRequestApproval;
use App\Models\PurchaseRequestReminder;
use App\Models\PurchaseRequestReminderRecipient;
use App\Services\ApprovalService;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab', 'for_me');

        $pendingForMe = Approval::with(['approvable', 'requester'])
            ->where('approver_id', auth()->id())
            ->where('status', 'pending')
            ->latest()
            ->get();

        // Purchase requests use their own unanimous-approval mechanism (not the
        // generic Approval model — see PurchaseRequest::seedApprovals()), so they
        // need to be surfaced here separately for the approver to actually find them.
        $pendingPurchaseRequestApprovals = PurchaseRequestApproval::with(['purchaseRequest.creator'])
            ->where('user_id', auth()->id())
            ->where('decision', 'pending')
            ->latest()
            ->get();

        // Purchase-request reminders notify a shared Settings-managed pool, not a per-user
        // decision row — any one recipient can pick it up (fulfilling it for everyone).
        $isReminderRecipient = PurchaseRequestReminderRecipient::where('user_id', auth()->id())->exists();
        $pendingReminders    = $isReminderRecipient
            ? PurchaseRequestReminder::with(['project', 'requester'])->where('status', 'pending')->latest()->get()
            : collect();

        // Maintenance reports' materials-used lines use the same unanimous-approval
        // mechanism as purchase requests (see MaintenanceReport::seedMaterialApprovals()).
        $pendingMaterialApprovals = MaintenanceReportMaterialApproval::with(['report.customer'])
            ->where('user_id', auth()->id())
            ->where('decision', 'pending')
            ->latest()
            ->get();

        // Same unanimous-approval mechanism, for the separate requested-materials release gate
        // (see MaintenanceReport::seedRequestedMaterialApprovals()).
        $pendingRequestedMaterialApprovals = MaintenanceReportRequestedMaterialApproval::with(['report.customer'])
            ->where('user_id', auth()->id())
            ->where('decision', 'pending')
            ->latest()
            ->get();

        // Maintenance requests/visit classifications are gated by a plain boolean flag on the
        // user, not a role or a Settings-managed pool — see User::is_maintenance_manager.
        $isMaintenanceManager = (bool) auth()->user()->is_maintenance_manager;

        $pendingMaintenanceRequests = $isMaintenanceManager
            ? MaintenanceRequest::with('customer')->pending()->latest()->get()
            : collect();

        $pendingVisitClassifications = $isMaintenanceManager
            ? MaintenanceVisit::with('customer')->where('status', 'customer_signed')->latest()->get()
            : collect();

        // A rule-triggered request can fan out into one Approval row per eligible
        // approver (OR logic) — collapse those back into a single summarizing row
        // per logical request, preferring a real decision over a cancelled sibling.
        $statusPriority = ['approved' => 0, 'rejected' => 1, 'pending' => 2, 'cancelled' => 3];

        $submittedByMe = Approval::with(['approvable', 'approver'])
            ->where('requested_by', auth()->id())
            ->get()
            ->groupBy(fn ($a) => "{$a->approvable_type}#{$a->approvable_id}#{$a->action}")
            ->map(fn ($group) => $group->sortBy(fn ($a) => $statusPriority[$a->status] ?? 9)->first())
            ->sortByDesc('created_at')
            ->values();

        $currentModule       = 'approvals';
        $currentModuleConfig = [
            'name'     => 'approvals.my_approvals',
            'icon'     => 'clipboard-check',
            'color'    => 'indigo',
            'route'    => 'approvals.index',
            'gradient' => 'from-indigo-500 to-indigo-700',
            'sections' => [],
        ];

        return view('approvals.index', compact('tab', 'pendingForMe', 'pendingPurchaseRequestApprovals', 'pendingReminders', 'pendingMaterialApprovals', 'pendingRequestedMaterialApprovals', 'pendingMaintenanceRequests', 'pendingVisitClassifications', 'submittedByMe', 'currentModule', 'currentModuleConfig'));
    }

    public function approve(Request $request, Approval $approval, ApprovalService $approvals)
    {
        abort_unless($approval->approver_id === auth()->id(), 403);

        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        if ($approval->isPending()) {
            $approvals->approve($approval, auth()->user(), $request->input('note'));
        }

        return back()->with('success', __('approvals.approved'));
    }

    public function reject(Request $request, Approval $approval, ApprovalService $approvals)
    {
        abort_unless($approval->approver_id === auth()->id(), 403);

        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        if ($approval->isPending()) {
            $approvals->reject($approval, auth()->user(), $request->input('note'));
        }

        return back()->with('success', __('approvals.rejected'));
    }
}
