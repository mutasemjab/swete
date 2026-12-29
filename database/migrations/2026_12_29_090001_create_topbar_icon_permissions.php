<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The four always-visible top navbar icons (appointments reminder, quotes-to-invoice,
 * contract-payments-to-invoice, approvals) are now gated by permission instead of
 * showing to everyone. Deliberately NOT auto-granted to any role here — the user
 * assigns these manually per role via Settings > Roles once this ships.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'topbar.appointments_reminder.view',
            'topbar.quotes_to_invoice.view',
            'topbar.contract_payments_to_invoice.view',
            'topbar.approvals.view',
        ] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'like', 'topbar.%')->delete();
    }
};
