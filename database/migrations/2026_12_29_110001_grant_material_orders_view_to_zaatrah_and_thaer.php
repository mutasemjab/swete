<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role-based grants can drift from what a specific real account actually holds (see the
 * 2026_12_27_144503 migration for the same pattern) — direct, additive safety net for these
 * two users specifically, per the user's explicit request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'material_orders.view', 'guard_name' => 'web']);

        foreach (['m@gmail.com', 'thaer@gmail.com'] as $email) {
            $user = User::where('email', $email)->first();
            if ($user && ! $user->hasPermissionTo('material_orders.view')) {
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
