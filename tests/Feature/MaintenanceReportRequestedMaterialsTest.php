<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceReportRequestedMaterialApprover;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\PriceQuote;
use App\Models\StockVoucher;
use App\Models\Unit;
use App\Models\User;
use App\Models\Customer;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Items 9/10 of the Dec 2026 batch: requested materials are a separate list from materials used,
 * with their own approver pool, and release (a draft transfer voucher into the technician's own
 * warehouse) additionally requires the report's linked price quote — if any — to be customer-accepted.
 */
class MaintenanceReportRequestedMaterialsTest extends TestCase
{
    private User $technician;
    private User $approver;
    private Material $material;
    private Branch $branch;
    private Currency $currency;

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
            'maintenance.view', 'maintenance.reports.edit', 'maintenance.reports.approve_materials',
            'quotations.price_quotes.create', 'quotations.price_quotes.edit', 'warehouse.view',
        ] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $mainWarehouse = Warehouse::create(['branch_id' => Branch::create(['name' => 'رئيسي'])->id, 'name' => 'Main', 'is_main' => true, 'status' => true]);
        $technicianWarehouse = Warehouse::create(['branch_id' => $mainWarehouse->branch_id, 'name' => 'Technician Van', 'status' => true]);

        $this->technician = User::factory()->create(['status' => true, 'warehouse_id' => $technicianWarehouse->id]);
        $this->approver = User::factory()->create(['status' => true]);
        $this->approver->givePermissionTo(['maintenance.view', 'maintenance.reports.edit', 'maintenance.reports.approve_materials', 'quotations.price_quotes.create', 'quotations.price_quotes.edit']);

        $this->branch = Branch::create(['name' => 'فرع الاختبار']);
        $this->currency = Currency::create(['name' => 'دينار', 'code' => 'JOD', 'exchange_rate' => 1]);
        $unit = Unit::create(['name' => 'قطعة', 'symbol' => 'pcs']);
        $category = MaterialCategory::create(['name' => 'Test']);
        $this->material = Material::create(['code' => 'REQ-MAT', 'name' => 'صمام', 'name_en' => 'Valve', 'unit_id' => $unit->id, 'category_id' => $category->id]);

        MaintenanceReportRequestedMaterialApprover::create(['user_id' => $this->approver->id]);
    }

    private function createReport(): MaintenanceReport
    {
        return MaintenanceReport::create([
            'number' => 'MR-TEST-1', 'template_name' => 'T',
            'customer_id' => Customer::create(['name' => 'عميل', 'code' => 'C1'])->id,
            'date' => now()->toDateString(), 'created_by' => $this->technician->id,
        ]);
    }

    private function addRequestedMaterials(MaintenanceReport $report, float $quantity = 5): void
    {
        $this->actingAs($this->approver)->put(route('maintenance-reports.update', $report), [
            'customer_id' => $report->customer_id, 'date' => $report->date->toDateString(),
            'requested_materials' => [['material_id' => $this->material->id, 'quantity' => $quantity]],
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_adding_requested_materials_seeds_approvers_and_notifies_warehouse_view_holders(): void
    {
        $warehouseViewer = User::factory()->create(['status' => true]);
        $warehouseViewer->givePermissionTo('warehouse.view');

        $report = $this->createReport();
        $this->addRequestedMaterials($report);
        $report->refresh();

        $this->assertSame('pending', $report->requested_materials_approval_status);
        $this->assertDatabaseHas('maintenance_report_requested_material_approvals', [
            'report_id' => $report->id, 'user_id' => $this->approver->id, 'decision' => 'pending',
        ]);
        $this->assertDatabaseHas('maintenance_notifications', [
            'user_id' => $warehouseViewer->id, 'kind' => 'materials_requested',
        ]);
    }

    public function test_external_purchases_officers_are_notified_too_even_without_warehouse_view(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'external_purchases_officer', 'guard_name' => 'web']);
        $purchasesOfficer = User::factory()->create(['status' => true]);
        $purchasesOfficer->assignRole('external_purchases_officer');

        $report = $this->createReport();
        $this->addRequestedMaterials($report);

        $this->assertDatabaseHas('maintenance_notifications', [
            'user_id' => $purchasesOfficer->id, 'kind' => 'materials_requested',
        ]);
    }

    public function test_unanimous_approval_without_a_linked_quote_releases_immediately(): void
    {
        $report = $this->createReport();
        $this->addRequestedMaterials($report);

        $this->actingAs($this->approver)->post(route('maintenance-reports.approve-requested-materials', $report))->assertRedirect();

        $report->refresh();
        $this->assertSame('approved', $report->requested_materials_approval_status);
        $this->assertNotNull($report->requested_materials_transfer_voucher_id);

        $voucher = StockVoucher::findOrFail($report->requested_materials_transfer_voucher_id);
        $this->assertSame('transfer', $voucher->type);
        $this->assertSame('draft', $voucher->status);
        $this->assertSame($this->technician->warehouse_id, $voucher->destination_warehouse_id);
    }

    public function test_release_waits_for_customer_quote_acceptance_then_fires_on_acceptance(): void
    {
        $report = $this->createReport();
        $this->addRequestedMaterials($report);

        $this->actingAs($this->approver)->post(route('price-quotes.store'), [
            'type' => 'quotation', 'customer_id' => $report->customer_id, 'branch_id' => $this->branch->id,
            'currency_id' => $this->currency->id, 'date' => now()->toDateString(), 'discount_type' => 'percent', 'discount_value' => 0,
            'items' => [['material_id' => $this->material->id, 'unit_id' => $this->material->unit_id, 'quantity' => 5, 'unit_price' => 10, 'notes' => ['']]],
            'report_id' => $report->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $report->refresh();
        $this->assertNotNull($report->price_quote_id);
        $quote = PriceQuote::findOrFail($report->price_quote_id);

        // Internal approver approves first — but the voucher must NOT appear yet: the customer
        // hasn't accepted the quote.
        $this->actingAs($this->approver)->post(route('maintenance-reports.approve-requested-materials', $report))->assertRedirect();
        $report->refresh();
        $this->assertSame('approved', $report->requested_materials_approval_status);
        $this->assertNull($report->requested_materials_transfer_voucher_id);

        // The customer now accepts the quote — this alone must trigger the release.
        $this->actingAs($this->approver)->post(route('price-quotes.customer-selection', $quote), [
            'version_number' => $quote->number, 'selection' => 'accept',
        ])->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertNotNull($report->requested_materials_transfer_voucher_id);
    }

    public function test_rejection_never_creates_a_voucher(): void
    {
        $report = $this->createReport();
        $this->addRequestedMaterials($report);

        $this->actingAs($this->approver)->post(route('maintenance-reports.reject-requested-materials', $report), ['note' => 'لا يوجد مخزون كافٍ'])->assertRedirect();

        $report->refresh();
        $this->assertSame('rejected', $report->requested_materials_approval_status);
        $this->assertNull($report->requested_materials_transfer_voucher_id);
    }
}
