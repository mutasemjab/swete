<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** The "Transfer to warehouse" button on a Purchase Invoice prefills a transfer voucher form. */
class PurchaseInvoiceTransferPrefillTest extends TestCase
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

        Permission::firstOrCreate(['name' => 'warehouse.vouchers.create', 'guard_name' => 'web']);
    }

    public function test_the_create_transfer_form_is_prefilled_from_a_purchase_invoice(): void
    {
        $user = User::factory()->create(['status' => true]);
        $user->givePermissionTo('warehouse.vouchers.create');

        $branch = Branch::create(['name' => 'فرع رئيسي', 'name_en' => 'Main branch']);
        $sourceWarehouse = Warehouse::create(['branch_id' => $branch->id, 'name' => 'مستودع البيادر', 'is_main' => true, 'status' => true]);
        $supplier = Supplier::create(['code' => 'S-1', 'name' => 'مورد تجريبي']);
        $unit = Unit::create(['name' => 'قطعة', 'symbol' => 'pcs']);
        $category = MaterialCategory::create(['name' => 'Test']);
        $material = Material::create(['code' => 'PIPE-1', 'name' => 'ماسورة', 'name_en' => 'Pipe', 'unit_id' => $unit->id, 'category_id' => $category->id]);

        $invoice = PurchaseInvoice::create([
            'number' => 'PI-1', 'supplier_id' => $supplier->id, 'supplier_invoice_number' => 'SUP-1',
            'warehouse_id' => $sourceWarehouse->id, 'date' => now(), 'subtotal' => 100, 'total' => 100,
            'created_by' => $user->id,
        ]);
        $invoice->items()->create(['material_id' => $material->id, 'quantity' => 10, 'unit_price' => 10, 'total' => 100]);

        $response = $this->actingAs($user)->get(route('warehouse.vouchers.create', [
            'type' => 'transfer', 'purchase_invoice_id' => $invoice->id,
        ]));

        $response->assertOk();
        $response->assertSee('PI-1');
        $response->assertSee((string) $material->id);
        // The prefilled JSON sits inside a double-quoted x-data="..." attribute — it must be
        // HTML-escaped (&quot;) or its own quotes would prematurely close the attribute and leak
        // the rest of the Alpine object onto the page as visible text.
        $response->assertSee('&quot;quantity&quot;:&quot;10.000&quot;', false);
        $response->assertSee('&quot;material_id&quot;', false);
    }
}
