<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * A module tile on the dashboard used to be gated only by the module's single base permission
 * (e.g. settings.users.view), even though every nested nav item under it carries its own,
 * narrower permission — so granting someone only a nested permission left the module
 * undiscoverable. See DashboardController::canSeeModule().
 */
class DashboardModuleVisibilityTest extends TestCase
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
        $this->seed(PermissionSeeder::class);
    }

    public function test_a_user_with_only_a_nested_settings_permission_still_sees_the_settings_tile(): void
    {
        $user = User::factory()->create(['status' => true]);
        $user->givePermissionTo('settings.maintenance_report_material_approvers.edit');

        $this->assertFalse($user->can('settings.users.view'));

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('modules', fn ($modules) => isset($modules['settings']));
    }

    public function test_a_user_with_no_permission_in_a_module_does_not_see_its_tile(): void
    {
        $user = User::factory()->create(['status' => true]);
        Permission::firstOrCreate(['name' => 'crm.view', 'guard_name' => 'web']);
        $user->givePermissionTo('crm.view');

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('modules', fn ($modules) => ! isset($modules['settings']) && isset($modules['crm']));
    }

    /**
     * clients.extra_fields.view also gates a nav item nested inside the Tenders module (defining
     * extra fields for tenders), but it's a generic cross-module permission already granted via
     * Customers/Suppliers — holding it must not make the unrelated Tenders tile appear too.
     */
    public function test_a_shared_cross_module_permission_does_not_leak_visibility_into_an_unrelated_module(): void
    {
        $user = User::factory()->create(['status' => true]);
        $user->givePermissionTo('clients.extra_fields.view');

        $this->assertFalse($user->can('tenders.view'));

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('modules', fn ($modules) => ! isset($modules['tenders']));
    }
}
