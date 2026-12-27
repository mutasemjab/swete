<?php

namespace Tests\Feature;

use App\Models\AlarmCode;
use App\Models\ControlSystem;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EquipmentCategory;
use App\Models\EquipmentManufacturer;
use App\Models\EquipmentModel;
use App\Models\EquipmentSubtype;
use App\Models\EquipmentUnit;
use App\Models\RefrigerantPtPoint;
use App\Models\User;
use App\Support\EquipmentPermissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EquipmentPermissionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'http://localhost',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'activitylog.enabled' => false,
        ]);
        app('url')->forceRootUrl('http://localhost');
        DB::purge('sqlite');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        $this->seed([PermissionSeeder::class, UserSeeder::class]);
    }

    public function test_equipment_permissions_are_visible_assignable_and_revocable_from_the_directory(): void
    {
        $role = Role::findByName('accountant', 'web');
        $original = $role->permissions->pluck('name')->all();
        $this->actingAs(User::where('email', 'alaa@gmail.com')->sole());
        $this->get(route('settings.permissions.index', ['role' => $role->id]))->assertOk()
            ->assertViewHas('permissions', fn ($groups) => $groups->has('equipment')
                && $groups['equipment']->count() === count(EquipmentPermissions::ALL))
            ->assertSee('equipment.subtypes.edit')->assertSee('equipment.reading_limits.manage');

        $this->put(route('settings.permissions.roles.update', $role), [
            'permissions' => [...$original, 'equipment.categories.create'],
        ])->assertRedirect();
        $accountant = User::where('email', 'labban@gmail.com')->sole();
        $this->actingAs($accountant)->get(route('equipment-categories.create'))->assertOk();

        $this->actingAs(User::where('email', 'alaa@gmail.com')->sole())
            ->put(route('settings.permissions.roles.update', $role), ['permissions' => $original])->assertRedirect();
        $this->actingAs($accountant->fresh())->get(route('equipment-categories.create'))->assertForbidden();
    }

    public function test_all_employees_can_view_every_equipment_section_and_only_the_three_staff_edit(): void
    {
        $records = $this->records();
        $editors = ['thaer@gmail.com', 'homran@gmail.com', 'm@gmail.com'];

        foreach (User::all() as $user) {
            $this->actingAs($user);
            foreach (config('modules.equipment.sections') as $section) {
                foreach ($section['items'] as $item) {
                    if ($item['permission'] === 'equipment.view') {
                        $this->get(route($item['route']))->assertOk();
                    }
                }
            }
            $this->get(route('equipment-units.show', $records['equipment_unit']))->assertOk();
            $this->get(route('equipment-units.qr', $records['equipment_unit']))->assertOk();
            $this->get(route('equipment-units.scan', $records['equipment_unit']->qr_token))
                ->assertRedirect(route('equipment-units.show', $records['equipment_unit']));
            $this->get(route('equipment-units.index', ['show_archived' => 1]))->assertOk();
            $this->get(route('documents.index', ['show_archived' => 1]))->assertOk();

            $canWrite = $user->hasRole('super-admin') || in_array($user->email, $editors, true);
            foreach (EquipmentPermissions::ALL as $permission) {
                $this->assertSame($permission === 'equipment.view' || $canWrite, $user->can($permission), $user->email.': '.$permission);
            }
            $index = $this->get(route('equipment-units.index'))->assertOk();
            if ($canWrite) {
                $index->assertSee(route('equipment-units.edit', $records['equipment_unit']), false);
                $this->get(route('equipment-units.edit', $records['equipment_unit']))->assertOk();
                $this->put(route('equipment-categories.update', $records['equipment_category']), [
                    'name' => 'Updated by '.$user->id, 'status' => 1,
                ])->assertRedirect();
                $this->assertSame('Updated by '.$user->id, $records['equipment_category']->fresh()->name);
            } else {
                $index->assertDontSee(route('equipment-units.create'), false)
                    ->assertDontSee(route('equipment-units.edit', $records['equipment_unit']), false)
                    ->assertDontSee('fa-trash', false);
                $this->get(route('documents.index'))->assertOk()
                    ->assertDontSee(route('documents.create'), false)
                    ->assertDontSee(route('documents.archive', $records['document']), false);
                $this->get(route('refrigerant-pt-points.index'))->assertOk()
                    ->assertDontSee('name="pressure_bar"', false)->assertDontSee('fa-trash', false);
            }
        }
    }

    public function test_every_equipment_route_checks_a_registered_permission_and_blocks_direct_write_requests(): void
    {
        $records = $this->records();
        $this->actingAs(User::where('email', 'labban@gmail.com')->sole());
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! preg_match('/^App\\\\Http\\\\Controllers\\\\(Equipment|Documents)\\\\/', $route->getActionName())) {
                continue;
            }
            $permissions = collect($route->gatherMiddleware())
                ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'permission:equipment.'));
            $this->assertNotEmpty($permissions->all(), $route->getName());
            foreach ($permissions as $permission) {
                $this->assertContains(substr($permission, strlen('permission:')), EquipmentPermissions::ALL, $route->getName());
            }
            if ($permissions->contains('permission:equipment.view')) {
                continue;
            }

            $parameters = [];
            foreach ($route->parameterNames() as $parameter) {
                $parameters[$parameter] = $records[$parameter];
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->json($method, route($route->getName(), $parameters))->assertForbidden();
                $checked++;
            }
        }

        $this->assertGreaterThan(40, $checked);
        $this->assertTrue($records['equipment_unit']->fresh()->is_active);
        $this->assertFalse($records['document']->fresh()->is_archived);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('equipment-units.index'))->assertForbidden();
    }

    public function test_upgrade_registers_missing_permissions_preserves_other_access_and_clears_old_write_grants(): void
    {
        $custom = Role::create(['name' => 'sales_crm', 'guard_name' => 'web']);
        $custom->givePermissionTo(['crm.view', 'equipment.documents.upload']);
        $sales = User::factory()->create();
        $sales->assignRole($custom);
        $sales->givePermissionTo(['equipment.units.edit', 'settings.users.view']);
        $noRole = User::factory()->create();
        $noRole->givePermissionTo('equipment.categories.delete');
        Permission::findByName('equipment.alarm_codes.edit', 'web')->delete();

        $migration = require database_path('migrations/2026_12_27_100001_register_equipment_permissions.php');
        $migration->up();
        $migration->up(); // Safe if an interrupted deployment retries.

        foreach ([$sales->fresh(), $noRole->fresh()] as $user) {
            $this->assertTrue($user->can('equipment.view'));
            foreach (array_diff(EquipmentPermissions::ALL, ['equipment.view']) as $permission) {
                $this->assertFalse($user->can($permission), $permission);
            }
        }
        $this->assertTrue($sales->fresh()->can('crm.view'));
        $this->assertTrue($sales->fresh()->can('settings.users.view'));
        foreach (['thaer@gmail.com', 'homran@gmail.com', 'm@gmail.com'] as $email) {
            $this->assertTrue(User::where('email', $email)->sole()->can('equipment.alarm_codes.edit'));
        }
        $this->assertSame(count(EquipmentPermissions::ALL), Permission::where('name', 'like', 'equipment.%')->count());
    }

    public function test_reading_limits_need_their_own_permission_and_survive_unrelated_edits(): void
    {
        $records = $this->records();
        $user = User::factory()->create();
        $user->givePermissionTo(['equipment.view', 'equipment.models.edit', 'equipment.units.edit']);
        $this->actingAs($user);

        foreach (['equipment-models' => $records['equipment_model'], 'equipment-units' => $records['equipment_unit']] as $resource => $record) {
            $limits = ['superheat' => ['low' => 4, 'high' => 8]];
            $record->update(['reading_limits' => $limits]);
            $this->get(route($resource.'.edit', $record))->assertOk()->assertDontSee('name="superheat_low"', false);
            $payload = $record->only(['name', 'model_number', 'customer_id', 'equipment_manufacturer_id', 'equipment_category_id', 'equipment_model_id', 'status']);
            $this->putJson(route($resource.'.update', $record), $payload)->assertRedirect();
            $this->assertSame($limits, $record->fresh()->reading_limits);
            $this->putJson(route($resource.'.update', $record), $payload + ['superheat_low' => 5, 'superheat_high' => 9])->assertForbidden();
            $this->assertSame($limits, $record->fresh()->reading_limits);
        }
    }

    private function records(): array
    {
        $customer = Customer::create(['code' => 'EQ-PERM', 'name' => 'Equipment customer']);
        $category = EquipmentCategory::create(['name' => 'Equipment category']);
        $subtype = EquipmentSubtype::create(['name' => 'Equipment subtype', 'equipment_category_id' => $category->id]);
        $manufacturer = EquipmentManufacturer::create(['name' => 'Equipment manufacturer']);
        $model = EquipmentModel::create([
            'model_number' => 'EQ-PERM', 'equipment_category_id' => $category->id, 'equipment_manufacturer_id' => $manufacturer->id,
        ]);
        $unit = EquipmentUnit::create([
            'name' => 'Equipment unit', 'customer_id' => $customer->id,
            'equipment_category_id' => $category->id, 'equipment_model_id' => $model->id, 'status' => 'operational', 'is_active' => true,
        ]);
        $type = DocumentType::create(['name' => 'Equipment document type']);
        $document = Document::create(['name' => 'Equipment manual', 'document_type_id' => $type->id, 'path' => 'documents/test.pdf']);
        $document->assignments()->create(['level' => 'all']);
        $controlSystem = ControlSystem::create(['name' => 'Equipment control system']);
        $alarm = AlarmCode::create([
            'control_system_id' => $controlSystem->id, 'code' => 'TEST', 'name_en' => 'Test alarm',
            'source_document_id' => $document->id, 'source_page' => 1,
        ]);
        $point = RefrigerantPtPoint::create(['refrigerant' => 'TEST', 'temperature_c' => 1, 'pressure_bar' => 1, 'source' => 'Test fixture']);

        return [
            'equipment_category' => $category, 'equipment_subtype' => $subtype,
            'equipment_manufacturer' => $manufacturer, 'equipment_model' => $model, 'equipment_unit' => $unit,
            'document_type' => $type, 'document' => $document, 'control_system' => $controlSystem,
            'alarm_code' => $alarm, 'refrigerant_pt_point' => $point,
        ];
    }
}
