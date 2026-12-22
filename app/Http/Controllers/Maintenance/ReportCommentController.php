<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\ModuleController;
use App\Models\MaintenanceReport;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportCommentController extends ModuleController
{
    protected string $module = 'maintenance';

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(MaintenanceReport::canManageDiscussion($user) || $user->hasRole('maintenance_technician'), 403);
        $reports = MaintenanceReport::with('customer')->withCount('comments');
        if (! MaintenanceReport::canManageDiscussion($user)) {
            $reports->where(fn ($query) => $query->where('created_by', $user->id)
                ->orWhereHas('visit', fn ($visit) => $visit->where('created_by', $user->id)));
        }

        return $this->moduleView('maintenance.reports.discussions', ['reports' => $reports->latest()->paginate(25)]);
    }

    public function show(Request $request, MaintenanceReport $maintenanceReport)
    {
        abort_unless($maintenanceReport->canDiscuss($request->user()), 403);
        $maintenanceReport->load(['comments.user', 'customer']);

        return $this->moduleView('maintenance.reports.discussion', ['report' => $maintenanceReport]);
    }

    public function store(Request $request, MaintenanceReport $maintenanceReport)
    {
        abort_unless($maintenanceReport->canDiscuss($request->user()), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        DB::transaction(function () use ($request, $maintenanceReport, $data) {
            $comment = $maintenanceReport->comments()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);
            $recipients = User::where('status', true)->where('id', '!=', $request->user()->id)
                ->where(function ($query) use ($maintenanceReport) {
                    $query->where('is_maintenance_manager', true)
                        ->orWhereHas('roles', fn ($roles) => $roles->whereIn('name', ['maintenance_manager', 'maintenance_staff']))
                        ->orWhereIn('id', array_filter([$maintenanceReport->created_by, $maintenanceReport->visit?->created_by]));
                })->get()->filter(fn ($user) => $maintenanceReport->canDiscuss($user));
            foreach ($recipients as $recipient) {
                DB::table('maintenance_notifications')->insert([
                    'user_id' => $recipient->id, 'kind' => 'report_comment', 'dedupe_key' => 'report_comment:'.$comment->id,
                    'data' => json_encode(['report_id' => $maintenanceReport->id, 'number' => $maintenanceReport->number, 'author' => $request->user()->name], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        return back()->with('success', __('maintenance.comment_added'));
    }
}
