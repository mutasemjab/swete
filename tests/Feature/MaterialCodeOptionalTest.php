<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MaterialCodeOptionalTest extends TestCase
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

        Permission::firstOrCreate(['name' => 'warehouse.materials.create', 'guard_name' => 'web']);
    }

    public function test_a_material_can_be_created_without_a_code(): void
    {
        $user = User::factory()->create(['status' => true]);
        $user->givePermissionTo('warehouse.materials.create');
        $category = MaterialCategory::create(['name' => 'Test']);
        $unit = Unit::create(['name' => 'قطعة', 'symbol' => 'pcs']);

        $this->actingAs($user)->post(route('warehouse.materials.store'), [
            'category_id' => $category->id, 'unit_id' => $unit->id, 'name' => 'مادة بدون رمز',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertNull(Material::sole()->code);
    }
}
