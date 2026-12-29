<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'warehouse.purchase_return_invoices.create', 'guard_name' => 'web']);

        foreach (Role::whereHas('permissions', fn ($q) => $q->where('name', 'warehouse.purchase_invoices.create'))->get() as $role) {
            $role->givePermissionTo('warehouse.purchase_return_invoices.create');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Access changes cannot be safely reversed without the previous assignments.
    }
};
