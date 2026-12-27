<?php

namespace App\Support;

use App\Models\MaintenanceContract;
use App\Models\MaintenanceNotification;
use App\Models\MaintenanceReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class MaintenanceNotifications
{
    public const KINDS = ['visit_reminder', 'emergency_limit'];

    public static function record(string $kind, string $key, array $data): void
    {
        $userIds = DB::table('maintenance_notification_recipients')->where('kind', $kind)->pluck('user_id');
        foreach (User::whereIn('id', $userIds)->where('status', true)->pluck('id') as $userId) {
            DB::table('maintenance_notifications')->insertOrIgnore([
                'user_id' => $userId, 'dedupe_key' => $key, 'kind' => $kind,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * Item 10 (Dec 2026 batch): everyone holding warehouse.view is notified when a report gets
     * requested materials — a fixed, permission-derived audience, unlike the other KINDS above
     * which go through the Settings-managed maintenance_notification_recipients pool.
     * external_purchases_officer is included too — these materials often need to be bought in,
     * which is that role's job even without warehouse.view itself.
     */
    public static function notifyMaterialsRequested(MaintenanceReport $report): void
    {
        $key = 'materials_requested:'.$report->id;

        $userIds = User::permission('warehouse.view')->where('status', true)->pluck('id');
        if (Role::where(['name' => 'external_purchases_officer', 'guard_name' => 'web'])->exists()) {
            $userIds = $userIds->merge(User::role('external_purchases_officer')->where('status', true)->pluck('id'));
        }
        $userIds = $userIds->unique();

        foreach ($userIds as $userId) {
            DB::table('maintenance_notifications')->insertOrIgnore([
                'user_id' => $userId, 'dedupe_key' => $key, 'kind' => 'materials_requested',
                'data' => json_encode([
                    'report_id' => $report->id, 'number' => $report->number,
                    'customer' => $report->customer?->localized_name,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public static function checkEmergencyLimit(MaintenanceContract $contract): void
    {
        if ($contract->emergency_visit_limit === null) {
            return;
        }
        $used = $contract->emergencyVisits()->count();
        if ($used > 0 && $used >= $contract->emergency_visit_limit) {
            self::record('emergency_limit', 'emergency:'.$contract->id.':'.$contract->emergency_visit_limit, [
                'contract_id' => $contract->id, 'number' => $contract->number,
                'limit' => $contract->emergency_visit_limit, 'used' => $used,
            ]);
        }
    }
}
