<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * materials.quick-store was gated by tenders.view|quotations.view|split_units.view only — a
 * warehouse_officer creating a Purchase Order or Material Request has none of those, so the
 * already-embedded "add new material" button there 403'd. See [[feedback_permissions_per_section]].
 */
class MaterialQuickStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'activitylog.enabled' => false, 'app.url' => 'http://localhost',
        ]);
        DB::purge('sqlite');
        app('url')->forceRootUrl('http://localhost');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
    }

    public function test_a_material_requests_creator_without_tenders_or_quotations_access_can_quick_add_a_draft_material(): void
    {
        Permission::firstOrCreate(['name' => 'warehouse.material_requests.create', 'guard_name' => 'web']);
        $user = User::factory()->create(['status' => true]);
        $user->givePermissionTo('warehouse.material_requests.create');

        $category = MaterialCategory::create(['name' => 'Test']);
        $unit = Unit::create(['name' => 'قطعة', 'symbol' => 'pcs']);

        $response = $this->actingAs($user)->postJson(route('warehouse.materials.quick-store'), [
            'name' => 'مادة جديدة', 'category_id' => $category->id, 'unit_id' => $unit->id,
        ]);

        $response->assertOk();
        $this->assertTrue(Material::sole()->is_draft);
    }
}
