<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaintenanceRequestVisibilityTest extends TestCase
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

    public function test_preferred_date_and_photo_submitted_by_customer_reach_the_manager_approval_screen(): void
    {
        Storage::fake('local');

        $customer = Customer::create(['name' => 'عميل الاختبار', 'code' => 'MR-TEST']);
        $manager = User::where('email', 'homran@gmail.com')->sole();

        $this->actingAs($customer, 'customer')->post(route('customer-portal.maintenance-requests.store'), [
            'description' => 'المكيف لا يبرد',
            'preferred_date' => '2027-01-15',
            'photo' => UploadedFile::fake()->image('ac.jpg'),
        ])->assertRedirect(route('customer-portal.dashboard'));

        $response = $this->actingAs($manager)->get(route('approvals.index'));

        $response->assertOk();
        $response->assertSee('2027-01-15');
        $response->assertSee(__('maintenance.request_view_photo'));
    }
}
