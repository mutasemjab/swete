<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PurchaseOrderAttachmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'activitylog.enabled' => false,
            'filesystems.default' => 'public', 'app.url' => 'http://localhost',
        ]);
        DB::purge('sqlite');
        app('url')->forceRootUrl('http://localhost');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        Storage::fake('public');

        Permission::firstOrCreate(['name' => 'warehouse.purchase_orders.edit', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'warehouse.view', 'guard_name' => 'web']);
    }

    private function order(User $user): PurchaseOrder
    {
        $supplier = Supplier::create(['code' => 'S-1', 'name' => 'مورد تجريبي']);

        return PurchaseOrder::create([
            'number' => 'PO-1', 'supplier_id' => $supplier->id, 'date' => now(),
            'status' => 'draft', 'created_by' => $user->id,
        ]);
    }

    public function test_a_user_with_edit_permission_can_attach_and_remove_a_file(): void
    {
        $editor = User::factory()->create(['status' => true]);
        $editor->givePermissionTo('warehouse.purchase_orders.edit');
        $order = $this->order($editor);

        $this->actingAs($editor)->post(route('purchase-orders.attachments.store', $order), [
            'file' => UploadedFile::fake()->create('quote.pdf', 100), 'label' => 'عرض سعر المورد',
        ])->assertRedirect();

        $attachment = $order->fresh()->attachments->sole();
        $this->assertSame('عرض سعر المورد', $attachment->label);
        Storage::disk('public')->assertExists($attachment->path);

        $this->actingAs($editor)->delete(route('purchase-orders.attachments.destroy', [$order, $attachment]))->assertRedirect();
        $this->assertSame(0, $order->fresh()->attachments()->count());
        Storage::disk('public')->assertMissing($attachment->path);
    }

    public function test_a_user_without_edit_permission_cannot_attach_a_file(): void
    {
        $viewer = User::factory()->create(['status' => true]);
        $viewer->givePermissionTo('warehouse.view');
        $order = $this->order($viewer);

        $this->actingAs($viewer)->post(route('purchase-orders.attachments.store', $order), [
            'file' => UploadedFile::fake()->create('quote.pdf', 100),
        ])->assertForbidden();
    }
}
