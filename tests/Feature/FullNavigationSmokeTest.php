<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FullNavigationSmokeTest extends TestCase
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

    public function test_every_nav_item_opens_without_crashing_for_every_role_that_can_see_it(): void
    {
        $users = [
            'super-admin' => User::where('email', 'alaa@gmail.com')->sole(),
            'project_manager' => User::where('email', 'm@gmail.com')->sole(),
            'maintenance_staff' => User::where('email', 'thaer@gmail.com')->sole(),
            'accountant' => User::where('email', 'labban@gmail.com')->sole(),
            'warehouse_officer' => User::where('email', 'roshdy@gmail.com')->sole(),
            'external_purchases_officer' => User::where('email', 'r@gmail.com')->sole(),
            'maintenance_manager' => User::where('email', 'homran@gmail.com')->sole(),
            'maintenance_technician' => User::where('email', 'khalil@gmail.com')->sole(),
        ];
        $branchManager = User::factory()->create(['email' => 'branch-manager-smoke@test.local']);
        $branchManager->assignRole('branch_manager');
        $users['branch_manager'] = $branchManager;

        $items = [];
        $walk = function (array $arr) use (&$walk, &$items) {
            foreach ($arr as $k => $v) {
                if (is_array($v)) {
                    $walk($v);
                } elseif ($k === 'route' && isset($arr['permission'])) {
                    $items[] = ['route' => $v, 'permission' => $arr['permission']];
                }
            }
        };
        $walk(config('modules'));

        $failures = [];
        $tested = 0;
        foreach ($items as $item) {
            if ($item['route'] === '#' || ! \Illuminate\Support\Facades\Route::has($item['route'])) {
                continue;
            }
            try {
                $url = route($item['route']);
            } catch (UrlGenerationException $e) {
                continue; // needs a route-model-binding parameter, out of scope for this smoke test
            }

            foreach ($users as $roleName => $user) {
                if (! $user->can($item['permission'])) {
                    continue;
                }
                $tested++;
                $status = $this->actingAs($user)->get($url)->getStatusCode();
                if ($status >= 500) {
                    $failures[] = "{$item['route']} ({$item['permission']}) as {$roleName} => HTTP {$status}";
                }
            }
        }

        $this->assertGreaterThan(50, $tested, 'Sanity check: expected to actually exercise a large number of route/role combinations.');
        $this->assertEmpty($failures, "Routes that crashed for a role allowed to see them:\n".implode("\n", $failures));
    }
}
