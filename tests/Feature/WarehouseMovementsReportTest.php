<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\StockVoucher;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** The warehouse "جرد" report lists receipt, issue, and transfer movements per warehouse. */
class WarehouseMovementsReportTest extends TestCase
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

        Permission::firstOrCreate(['name' => 'warehouse.reports.view', 'guard_name' => 'web']);
    }

    public function test_the_report_lists_receipt_issue_and_transfer_movements_per_warehouse(): void
    {
        $user = User::factory()->create(['status' => true]);
        $user->givePermissionTo('warehouse.reports.view');

        $branch = Branch::create(['name' => 'فرع رئيسي', 'name_en' => 'Main branch']);
        $warehouseA = Warehouse::create(['branch_id' => $branch->id, 'name' => 'مستودع أ', 'is_main' => true, 'status' => true]);
        $warehouseB = Warehouse::create(['branch_id' => $branch->id, 'name' => 'مستودع ب', 'is_main' => false, 'status' => true]);
        $unit = Unit::create(['name' => 'قطعة', 'symbol' => 'pcs']);
        $category = MaterialCategory::create(['name' => 'Test']);
        $material = Material::create(['code' => 'PIPE-1', 'name' => 'ماسورة', 'name_en' => 'Pipe', 'unit_id' => $unit->id, 'category_id' => $category->id]);

        $receipt = StockVoucher::create([
            'type' => 'receipt', 'number' => 'REC-1', 'warehouse_id' => $warehouseA->id,
            'date' => now(), 'status' => 'draft', 'created_by' => $user->id,
        ]);
        $receipt->items()->create(['material_id' => $material->id, 'quantity' => 100]);
        $receipt->post($user);

        $issue = StockVoucher::create([
            'type' => 'issue', 'number' => 'ISS-1', 'warehouse_id' => $warehouseA->id,
            'date' => now(), 'status' => 'draft', 'created_by' => $user->id,
        ]);
        $issue->items()->create(['material_id' => $material->id, 'quantity' => 20]);
        $issue->post($user);

        $transfer = StockVoucher::create([
            'type' => 'transfer', 'number' => 'TRF-1', 'warehouse_id' => $warehouseA->id,
            'destination_warehouse_id' => $warehouseB->id,
            'date' => now(), 'status' => 'draft', 'created_by' => $user->id,
        ]);
        $transfer->items()->create(['material_id' => $material->id, 'quantity' => 10]);
        $transfer->post($user);

        $response = $this->actingAs($user)->get(route('warehouse.reports.stocktake'));

        $response->assertOk();
        $response->assertSee('REC-1');
        $response->assertSee('ISS-1');
        $response->assertSee('TRF-1');

        // Filtering to warehouse A must still show its own transfer-out leg but not warehouse B's transfer-in leg.
        $onlyA = $this->actingAs($user)->get(route('warehouse.reports.stocktake', ['warehouse_id' => $warehouseA->id]));
        $onlyA->assertSee('TRF-1');
        $onlyA->assertSee(__('warehouse.report_transfer_out'));
        $onlyA->assertDontSee(__('warehouse.report_transfer_in'));

        // Filtering by voucher type to "issue" only shows the issue voucher.
        $onlyIssue = $this->actingAs($user)->get(route('warehouse.reports.stocktake', ['voucher_type' => 'issue']));
        $onlyIssue->assertSee('ISS-1');
        $onlyIssue->assertDontSee('REC-1');
        $onlyIssue->assertDontSee('TRF-1');
    }
}
