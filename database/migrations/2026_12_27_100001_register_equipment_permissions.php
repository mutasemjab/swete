<?php

use App\Models\User;
use App\Support\EquipmentPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            foreach (EquipmentPermissions::ALL as $name) {
                Permission::findOrCreate($name, 'web');
            }

            $writePermissions = Permission::where('guard_name', 'web')
                ->where('name', 'like', 'equipment.%')->where('name', '!=', 'equipment.view')->get();

            // Update only equipment grants; preserve every other module's custom access.
            foreach (Role::where('guard_name', 'web')->get() as $role) {
                $role->revokePermissionTo($writePermissions);
                $role->givePermissionTo(in_array($role->name, [...EquipmentPermissions::EDITOR_ROLES, 'super-admin'], true)
                    ? EquipmentPermissions::ALL : ['equipment.view']);
            }

            foreach (User::with('roles.permissions')->get() as $user) {
                $user->revokePermissionTo($writePermissions);
                if (! $user->hasPermissionTo('equipment.view')) {
                    $user->givePermissionTo('equipment.view');
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Access changes cannot be safely reversed without the previous assignments.
        // Retain the catalog and grants rather than delete pre-existing permissions.
    }
};
