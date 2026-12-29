<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['material_request_items', 'material_requests'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Cannot retire a populated warehouse table: {$table}.");
            }
        }
        Schema::dropIfExists('material_request_items');
        Schema::dropIfExists('material_requests');
        DB::table('permissions')->whereIn('name', [
            'warehouse.material_requests.create', 'warehouse.material_requests.approve', 'warehouse.material_requests.fulfill',
        ])->delete();
        DB::table('migrations')->whereIn('migration', [
            '2026_09_05_010009_create_material_requests_table', '2026_09_05_010010_create_material_request_items_table',
        ])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The retired module and its creation migrations are no longer part of this application.
    }
};
