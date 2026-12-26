<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MaintenanceReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MaintenancePerformanceReportTest extends TestCase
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

    public function test_report_groups_reports_by_technician_within_the_date_range_only(): void
    {
        $manager = User::factory()->create(['status' => true]);
        Permission::firstOrCreate(['name' => 'maintenance.performance_report.view', 'guard_name' => 'web']);
        $manager->givePermissionTo('maintenance.performance_report.view');

        $technicianA = User::factory()->create(['status' => true]);
        $technicianB = User::factory()->create(['status' => true]);
        $customer1 = Customer::create(['code' => 'C1', 'name' => 'Customer One']);
        $customer2 = Customer::create(['code' => 'C2', 'name' => 'Customer Two']);

        // Technician A: 2 reports across 2 different customers, inside the range.
        MaintenanceReport::create(['number' => 'R1', 'template_name' => 'T', 'customer_id' => $customer1->id, 'date' => '2026-12-10', 'created_by' => $technicianA->id]);
        MaintenanceReport::create(['number' => 'R2', 'template_name' => 'T', 'customer_id' => $customer2->id, 'date' => '2026-12-11', 'created_by' => $technicianA->id]);
        // Technician B: 1 report, inside the range.
        MaintenanceReport::create(['number' => 'R3', 'template_name' => 'T', 'customer_id' => $customer1->id, 'date' => '2026-12-12', 'created_by' => $technicianB->id]);
        // Outside the filtered range — must not count.
        MaintenanceReport::create(['number' => 'R4', 'template_name' => 'T', 'customer_id' => $customer1->id, 'date' => '2026-01-01', 'created_by' => $technicianA->id]);

        $response = $this->actingAs($manager)
            ->get(route('maintenance-performance-report.index', ['from' => '2026-12-01', 'to' => '2026-12-31']));

        $response->assertOk();
        $rows = $response->viewData('rows');
        $this->assertCount(2, $rows);
        $byTechnician = $rows->keyBy(fn ($row) => $row['technician']->id);
        $this->assertSame(2, $byTechnician[$technicianA->id]['customers_visited']);
        $this->assertSame(2, $byTechnician[$technicianA->id]['reports_count']);
        $this->assertSame(1, $byTechnician[$technicianB->id]['reports_count']);
    }

    public function test_requires_permission(): void
    {
        $user = User::factory()->create(['status' => true]);
        $this->actingAs($user)->get(route('maintenance-performance-report.index'))->assertForbidden();
    }
}
