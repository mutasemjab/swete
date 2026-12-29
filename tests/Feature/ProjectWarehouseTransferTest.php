<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Project;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * A project's own warehouse is auto-provisioned when it becomes active, carries through a
 * purchase order and invoice, and the "transfer to warehouse" step that moves received stock into
 * it keeps the project + unit cost so the warehouse movements report can show the project's
 * incoming value.
 */
class ProjectWarehouseTransferTest extends TestCase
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

        foreach ([
            'warehouse.purchase_orders.create', 'warehouse.purchase_invoices.create',
            'warehouse.vouchers.create', 'warehouse.reports.view', 'warehouse.view',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    public function test_a_projects_warehouse_carries_its_received_stock_value_through_to_the_report(): void
    {
        $user = User::factory()->create(['status' => true]);
        $user->givePermissionTo([
            'warehouse.purchase_orders.create', 'warehouse.purchase_invoices.create',
            'warehouse.vouchers.create', 'warehouse.reports.view', 'warehouse.view',
        ]);

        $branch = Branch::create(['name' => 'فرع رئيسي', 'name_en' => 'Main branch']);
        $mainWarehouse = Warehouse::create(['branch_id' => $branch->id, 'name' => 'مستودع البيادر', 'is_main' => true, 'status' => true]);
        $supplier = Supplier::create(['code' => 'S-1', 'name' => 'مورد تجريبي']);
        $unit = Unit::create(['name' => 'قطعة', 'symbol' => 'pcs']);
        $category = MaterialCategory::create(['name' => 'Test']);
        $material = Material::create(['code' => 'PIPE-1', 'name' => 'ماسورة', 'name_en' => 'Pipe', 'unit_id' => $unit->id, 'category_id' => $category->id]);

        // Becoming active auto-provisions the project's own dedicated warehouse.
        $project = Project::create([
            'number' => 'PRJ-1', 'title' => 'مشروع تجريبي', 'title_en' => 'Test Project',
            'status' => 'under_review', 'created_by' => $user->id, 'is_current' => true, 'version' => 1,
        ]);
        $this->assertNull(Warehouse::where('project_id', $project->id)->first());
        $project->update(['status' => 'active']);
        $projectWarehouse = Warehouse::where('project_id', $project->id)->first();
        $this->assertNotNull($projectWarehouse);

        // A purchase order for this project, converted into an invoice — the project carries over.
        $order = PurchaseOrder::create([
            'number' => 'PO-1', 'supplier_id' => $supplier->id, 'project_id' => $project->id,
            'date' => now(), 'status' => 'draft', 'created_by' => $user->id,
        ]);
        $order->items()->create(['material_id' => $material->id, 'quantity' => 10, 'unit_price' => 25, 'total' => 250]);

        $this->actingAs($user)->post(route('purchase-invoices.store'), [
            'supplier_id' => $supplier->id, 'supplier_invoice_number' => 'SUP-1',
            'warehouse_id' => $mainWarehouse->id, 'project_id' => $project->id, 'purchase_order_id' => $order->id,
            'date' => now()->toDateString(),
            'items' => [['material_id' => $material->id, 'quantity' => 10, 'unit_price' => 25]],
        ])->assertRedirect();

        $invoice = PurchaseInvoice::sole();
        $this->assertSame($project->id, $invoice->project_id);

        // The "transfer to warehouse" form defaults to this project's own warehouse and carries cost.
        $createResponse = $this->actingAs($user)->get(route('warehouse.vouchers.create', [
            'type' => 'transfer', 'purchase_invoice_id' => $invoice->id,
        ]));
        $createResponse->assertOk();
        $createResponse->assertSee('&quot;unit_cost&quot;:&quot;25.0000&quot;', false);

        $this->actingAs($user)->post(route('warehouse.vouchers.store', ['type' => 'transfer']), [
            'warehouse_id' => $mainWarehouse->id, 'destination_warehouse_id' => $projectWarehouse->id,
            'project_id' => $project->id, 'date' => now()->toDateString(), 'reference_no' => $invoice->number,
            'items' => [['material_id' => $material->id, 'quantity' => 10, 'unit_cost' => 25]],
        ])->assertRedirect();

        $transfer = \App\Models\StockVoucher::where('type', 'transfer')->sole();
        $this->assertSame($project->id, $transfer->project_id);
        $transfer->post($user);

        // The warehouse movements report shows the project's warehouse received 10 units worth 250.
        $report = $this->actingAs($user)->get(route('warehouse.reports.stocktake', ['warehouse_id' => $projectWarehouse->id]));
        $report->assertOk();
        $report->assertSee(number_format(250, 3), false);
        $report->assertSee($project->title);
    }
}
