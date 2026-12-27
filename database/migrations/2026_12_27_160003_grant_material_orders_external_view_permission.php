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
        Permission::firstOrCreate(['name' => 'material_orders.external.view', 'guard_name' => 'web']);

        $role = Role::where(['name' => 'external_purchases_officer', 'guard_name' => 'web'])->first();
        if ($role) {
            $role->givePermissionTo('material_orders.external.view');

            foreach (User::role('external_purchases_officer')->get() as $user) {
                if (! $user->hasPermissionTo('material_orders.external.view')) {
                    $user->givePermissionTo('material_orders.external.view');
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Access changes cannot be safely reversed without the previous assignments.
    }
};
