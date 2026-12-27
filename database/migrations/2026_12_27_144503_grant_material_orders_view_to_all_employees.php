<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'material_orders.view', 'guard_name' => 'web']);

        // Material Order Tickets is meant to be open to every employee — grant it per role,
        // and per user too as a safety net for any account whose role setup has drifted.
        foreach (Role::where('guard_name', 'web')->get() as $role) {
            $role->givePermissionTo('material_orders.view');
        }
        foreach (User::all() as $user) {
            if (! $user->hasPermissionTo('material_orders.view')) {
                $user->givePermissionTo('material_orders.view');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Access changes cannot be safely reversed without the previous assignments.
    }
};
