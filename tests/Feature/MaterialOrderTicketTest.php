<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\MaterialOrderTicket;
use App\Models\PriceQuote;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Item 13 of the Dec 2026 batch: a simple, company-wide "I need this material/item" ticket. */
class MaterialOrderTicketTest extends TestCase
{
    private User $requester;
    private User $warehouseViewer;
    private Material $material;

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

        foreach (['material_orders.view', 'warehouse.view', 'warehouse.purchase_orders.create'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $this->requester = User::factory()->create(['status' => true]);
        $this->requester->givePermissionTo('material_orders.view');

        $this->warehouseViewer = User::factory()->create(['status' => true]);
        $this->warehouseViewer->givePermissionTo(['material_orders.view', 'warehouse.view', 'warehouse.purchase_orders.create']);

        $unit = Unit::create(['name' => 'قطعة', 'symbol' => 'pcs']);
        $category = MaterialCategory::create(['name' => 'Test']);
        $this->material = Material::create(['code' => 'MOT-MAT', 'name' => 'فلتر', 'name_en' => 'Filter', 'unit_id' => $unit->id, 'category_id' => $category->id]);
    }

    public function test_a_ticket_needs_a_description_photo_or_item(): void
    {
        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [])
            ->assertSessionHasErrors('description');

        $this->assertDatabaseCount('material_order_tickets', 0);
    }

    public function test_creating_a_ticket_notifies_warehouse_view_holders_but_not_the_requester(): void
    {
        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [
            'description' => 'بحاجة فلتر جديد',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $ticket = MaterialOrderTicket::sole();
        $this->assertDatabaseHas('maintenance_notifications', [
            'user_id' => $this->warehouseViewer->id, 'kind' => 'material_order_ticket_created',
        ]);
        $this->assertDatabaseMissing('maintenance_notifications', ['user_id' => $this->requester->id]);
        $this->assertSame('open', $ticket->status);
    }

    public function test_a_user_explicitly_shared_on_a_new_ticket_is_notified_even_without_warehouse_view(): void
    {
        $sharedWith = User::factory()->create(['status' => true]);

        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [
            'description'      => 'بحاجة فلتر جديد',
            'visible_user_ids' => [$sharedWith->id],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('maintenance_notifications', [
            'user_id' => $sharedWith->id, 'kind' => 'material_order_ticket_created',
        ]);
    }

    public function test_a_user_not_shared_and_without_warehouse_view_is_not_notified_of_a_new_ticket(): void
    {
        $uninvolved = User::factory()->create(['status' => true]);

        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), ['description' => 'بحاجة فلتر جديد'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('maintenance_notifications', [
            'user_id' => $uninvolved->id, 'kind' => 'material_order_ticket_created',
        ]);
    }

    public function test_editing_visibility_notifies_newly_shared_users_but_not_existing_ones_again(): void
    {
        $ticket = MaterialOrderTicket::create([
            'number' => 'MOT-TEST-0001', 'requested_by' => $this->requester->id,
            'description' => 'desc', 'status' => 'open',
        ]);
        $existing = User::factory()->create(['status' => true]);
        $ticket->visibleUsers()->sync([$existing->id]);
        DB::table('maintenance_notifications')->truncate();

        $newlyShared = User::factory()->create(['status' => true]);
        $this->actingAs($this->requester)->patch(route('material-order-tickets.visibility.update', $ticket), [
            'visible_user_ids' => [$existing->id, $newlyShared->id],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('maintenance_notifications', [
            'user_id' => $newlyShared->id, 'kind' => 'material_order_ticket_created',
        ]);
        $this->assertDatabaseMissing('maintenance_notifications', [
            'user_id' => $existing->id, 'kind' => 'material_order_ticket_created',
        ]);
    }

    public function test_only_the_requester_shared_users_and_warehouse_view_holders_can_see_a_ticket(): void
    {
        $outsider = User::factory()->create(['status' => true]);
        $outsider->givePermissionTo('material_orders.view');
        $sharedWith = User::factory()->create(['status' => true]);
        $sharedWith->givePermissionTo('material_orders.view');

        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [
            'description' => 'طلب خاص', 'visible_user_ids' => [$sharedWith->id],
        ])->assertSessionHasNoErrors();
        $ticket = MaterialOrderTicket::sole();

        $this->actingAs($outsider)->get(route('material-order-tickets.show', $ticket))->assertForbidden();
        $this->actingAs($sharedWith)->get(route('material-order-tickets.show', $ticket))->assertOk();
        $this->actingAs($this->warehouseViewer)->get(route('material-order-tickets.show', $ticket))->assertOk();
        $this->actingAs($this->requester)->get(route('material-order-tickets.show', $ticket))->assertOk();
    }

    public function test_the_requester_can_edit_who_the_ticket_is_shared_with(): void
    {
        $umRasmi = User::factory()->create(['status' => true]);
        $umRasmi->givePermissionTo('material_orders.view');

        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), ['description' => 'طلب'])
            ->assertSessionHasNoErrors();
        $ticket = MaterialOrderTicket::sole();

        $this->actingAs($this->requester)->patch(route('material-order-tickets.visibility.update', $ticket), [
            'visible_user_ids' => [$umRasmi->id],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue($ticket->visibleUsers()->whereKey($umRasmi->id)->exists());
        $this->actingAs($umRasmi)->get(route('material-order-tickets.show', $ticket))->assertOk();
    }

    public function test_an_outsider_cannot_edit_ticket_sharing(): void
    {
        $outsider = User::factory()->create(['status' => true]);
        $outsider->givePermissionTo('material_orders.view');

        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), ['description' => 'طلب'])
            ->assertSessionHasNoErrors();
        $ticket = MaterialOrderTicket::sole();

        $this->actingAs($outsider)->patch(route('material-order-tickets.visibility.update', $ticket), [
            'visible_user_ids' => [$outsider->id],
        ])->assertForbidden();
    }

    public function test_an_item_line_can_optionally_carry_a_price(): void
    {
        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [
            'items' => [['material_id' => $this->material->id, 'quantity' => 5, 'price' => 2.5]],
        ])->assertSessionHasNoErrors();

        $this->assertSame('2.5000', MaterialOrderTicket::sole()->items()->sole()->price);
    }

    public function test_an_item_line_works_without_a_price(): void
    {
        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [
            'items' => [['material_id' => $this->material->id, 'quantity' => 5]],
        ])->assertSessionHasNoErrors();

        $this->assertNull(MaterialOrderTicket::sole()->items()->sole()->price);
    }

    public function test_a_ticket_can_optionally_be_linked_to_a_project(): void
    {
        $project = Project::create([
            'number' => 'P-1', 'title' => 'مشروع تجريبي',
            'created_by' => $this->requester->id, 'status' => 'active', 'is_current' => true,
        ]);

        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [
            'description' => 'بحاجة مواد للمشروع', 'project_id' => $project->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($project->id, MaterialOrderTicket::sole()->project_id);
    }

    public function test_a_ticket_can_optionally_be_linked_to_a_customer_price_quote(): void
    {
        $customer = Customer::create(['code' => 'C-1', 'name' => 'عميل تجريبي']);
        $branch = Branch::create(['name' => 'فرع', 'name_en' => 'Branch']);
        $currency = Currency::create(['name' => 'دينار', 'name_en' => 'Dinar', 'code' => 'JOD', 'symbol' => 'JD']);
        $priceQuote = PriceQuote::create([
            'number' => 'PQ-1', 'customer_id' => $customer->id, 'date' => now(),
            'branch_id' => $branch->id, 'currency_id' => $currency->id, 'created_by' => $this->requester->id,
        ]);

        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [
            'description' => 'بحاجة مواد لعرض السعر', 'price_quote_id' => $priceQuote->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($priceQuote->id, MaterialOrderTicket::sole()->price_quote_id);
    }

    public function test_requesting_materials_from_a_price_quote_creates_a_ticket_with_only_the_chosen_items(): void
    {
        $customer = Customer::create(['code' => 'C-2', 'name' => 'عميل تجريبي 2']);
        $branch = Branch::create(['name' => 'فرع', 'name_en' => 'Branch']);
        $currency = Currency::create(['name' => 'دينار', 'name_en' => 'Dinar', 'code' => 'JOD', 'symbol' => 'JD']);
        $priceQuote = PriceQuote::create([
            'number' => 'PQ-2', 'customer_id' => $customer->id, 'date' => now(),
            'branch_id' => $branch->id, 'currency_id' => $currency->id, 'created_by' => $this->requester->id,
        ]);
        $wantedItem = $priceQuote->items()->create(['material_id' => $this->material->id, 'quantity' => 4]);
        $otherMaterial = Material::create(['code' => 'MOT-MAT-2', 'name' => 'زيت', 'name_en' => 'Oil', 'unit_id' => $this->material->unit_id, 'category_id' => $this->material->category_id]);
        $priceQuote->items()->create(['material_id' => $otherMaterial->id, 'quantity' => 1]);

        $this->actingAs($this->requester)->post(route('price-quotes.request-materials', $priceQuote), [
            'item_ids' => [$wantedItem->id],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $ticket = MaterialOrderTicket::sole();
        $this->assertSame($priceQuote->id, $ticket->price_quote_id);
        $this->assertStringContainsString('فلتر', $ticket->description);
        $this->assertStringNotContainsString('زيت', $ticket->description);
        $this->assertSame(1, $ticket->items()->count());
        $this->assertSame($this->material->id, $ticket->items()->first()->material_id);
    }

    public function test_only_warehouse_view_holders_can_add_a_quote(): void
    {
        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), ['description' => 'طلب'])
            ->assertSessionHasNoErrors();
        $ticket = MaterialOrderTicket::sole();

        $this->actingAs($this->requester)->post(route('material-order-tickets.quotes.store', $ticket), [
            'supplier_id' => Supplier::create(['code' => 'S1', 'name' => 'Supplier', 'status' => true])->id, 'amount' => 50,
        ])->assertForbidden();
    }

    public function test_adding_a_quote_notifies_the_requester(): void
    {
        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), ['description' => 'طلب'])
            ->assertSessionHasNoErrors();
        $ticket = MaterialOrderTicket::sole();
        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Supplier', 'status' => true]);

        $this->actingAs($this->warehouseViewer)->post(route('material-order-tickets.quotes.store', $ticket), [
            'supplier_id' => $supplier->id, 'amount' => 50,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('maintenance_notifications', [
            'user_id' => $this->requester->id, 'kind' => 'ticket_quote_added',
        ]);
    }

    public function test_converting_a_quote_creates_a_purchase_order_prefilled_from_the_ticket_and_marks_it_converted(): void
    {
        $branch = Branch::create(['name' => 'فرع']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'name' => 'Main', 'is_main' => true, 'status' => true]);
        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Supplier One', 'status' => true]);

        $this->actingAs($this->requester)->post(route('material-order-tickets.store'), [
            'description' => 'بحاجة فلاتر',
            'items' => [['material_id' => $this->material->id, 'quantity' => 3, 'note' => 'عاجل']],
        ])->assertSessionHasNoErrors();
        $ticket = MaterialOrderTicket::sole();

        $this->actingAs($this->warehouseViewer)->post(route('material-order-tickets.quotes.store', $ticket), [
            'supplier_id' => $supplier->id, 'amount' => 75,
        ])->assertSessionHasNoErrors();
        $quote = $ticket->quotes()->sole();

        $this->actingAs($this->warehouseViewer)
            ->post(route('material-order-tickets.quotes.convert', [$ticket, $quote]))
            ->assertRedirect(route('purchase-orders.create', ['ticket_id' => $ticket->id, 'quote_id' => $quote->id, 'back' => route('material-order-tickets.show', $ticket)]));

        $this->actingAs($this->warehouseViewer)->post(route('purchase-orders.store'), [
            'ticket_id' => $ticket->id,
            'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'date' => now()->toDateString(),
            'items' => [['material_id' => $this->material->id, 'quantity' => 3, 'unit_price' => 20, 'notes' => 'عاجل']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $ticket->refresh();
        $this->assertSame('converted', $ticket->status);
        $this->assertNotNull($ticket->purchase_order_id);
        $order = PurchaseOrder::findOrFail($ticket->purchase_order_id);
        $this->assertSame($supplier->id, $order->supplier_id);
        $this->assertSame(1, $order->items()->count());
    }

    public function test_only_a_warehouse_view_holder_can_set_the_fulfillment_status(): void
    {
        $ticket = MaterialOrderTicket::create([
            'number' => 'MOT-TEST-0002', 'requested_by' => $this->requester->id,
            'description' => 'desc', 'status' => 'open',
        ]);

        $this->actingAs($this->requester)
            ->patch(route('material-order-tickets.fulfillment-status.update', $ticket), ['fulfillment_status' => 'available'])
            ->assertForbidden();

        $this->actingAs($this->warehouseViewer)
            ->patch(route('material-order-tickets.fulfillment-status.update', $ticket), ['fulfillment_status' => 'available'])
            ->assertSessionHasNoErrors();

        $this->assertSame('available', $ticket->fresh()->fulfillment_status);
    }

    public function test_setting_available_not_available_or_done_notifies_the_requester(): void
    {
        $ticket = MaterialOrderTicket::create([
            'number' => 'MOT-TEST-0005', 'requested_by' => $this->requester->id,
            'description' => 'desc', 'status' => 'open',
        ]);

        $this->actingAs($this->warehouseViewer)
            ->patch(route('material-order-tickets.fulfillment-status.update', $ticket), ['fulfillment_status' => 'not_available'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('maintenance_notifications', [
            'user_id' => $this->requester->id, 'kind' => 'ticket_fulfillment_reply',
        ]);
    }

    public function test_the_responder_does_not_notify_themselves_when_they_are_also_the_requester(): void
    {
        $ticket = MaterialOrderTicket::create([
            'number' => 'MOT-TEST-0006', 'requested_by' => $this->warehouseViewer->id,
            'description' => 'desc', 'status' => 'open',
        ]);

        $this->actingAs($this->warehouseViewer)
            ->patch(route('material-order-tickets.fulfillment-status.update', $ticket), ['fulfillment_status' => 'done'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('maintenance_notifications', [
            'user_id' => $this->warehouseViewer->id, 'kind' => 'ticket_fulfillment_reply',
        ]);
    }

    public function test_marking_a_ticket_as_external_purchase_creates_a_blank_entry_and_notifies_purchases_officers(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'external_purchases_officer', 'guard_name' => 'web']);
        $purchasesOfficer = User::factory()->create(['status' => true]);
        $purchasesOfficer->assignRole('external_purchases_officer');

        $ticket = MaterialOrderTicket::create([
            'number' => 'MOT-TEST-0003', 'requested_by' => $this->requester->id,
            'description' => 'desc', 'status' => 'open',
        ]);

        $this->actingAs($this->warehouseViewer)
            ->patch(route('material-order-tickets.fulfillment-status.update', $ticket), ['fulfillment_status' => 'external_purchase'])
            ->assertSessionHasNoErrors();

        $this->assertSame('external_purchase', $ticket->fresh()->fulfillment_status);
        $externalOrder = \App\Models\ExternalMaterialOrderTicket::where('ticket_id', $ticket->id)->sole();
        $this->assertNull($externalOrder->item);

        $this->assertDatabaseHas('maintenance_notifications', [
            'user_id' => $purchasesOfficer->id, 'kind' => 'external_purchase_ticket',
        ]);

        // Flipping it again doesn't spin up a second blank entry.
        $this->actingAs($this->warehouseViewer)
            ->patch(route('material-order-tickets.fulfillment-status.update', $ticket), ['fulfillment_status' => 'external_purchase']);
        $this->assertSame(1, \App\Models\ExternalMaterialOrderTicket::where('ticket_id', $ticket->id)->count());
    }

    public function test_the_external_tickets_page_requires_its_own_permission_and_lets_the_officer_fill_in_a_row(): void
    {
        $ticket = MaterialOrderTicket::create([
            'number' => 'MOT-TEST-0004', 'requested_by' => $this->requester->id,
            'description' => 'desc', 'status' => 'open',
        ]);
        $externalOrder = \App\Models\ExternalMaterialOrderTicket::create(['ticket_id' => $ticket->id]);

        $this->actingAs($this->requester)->get(route('external-material-order-tickets.index'))->assertForbidden();

        Permission::firstOrCreate(['name' => 'material_orders.external.view', 'guard_name' => 'web']);
        $officer = User::factory()->create(['status' => true]);
        $officer->givePermissionTo('material_orders.external.view');

        $this->actingAs($officer)->get(route('external-material-order-tickets.index'))
            ->assertOk()->assertSee($ticket->number);

        $this->actingAs($officer)->patch(route('external-material-order-tickets.update', $externalOrder), [
            'item' => 'THERMOSTAT', 'location' => 'qais amro', 'spare_part_name' => 'THERMOSTAT V6C',
            'part_number' => '7625603-CS', 'list_price' => 34.67, 'qty' => 10, 'total' => 346.7,
            'lead_time' => 'Available', 'sc' => 'S.C 082-2026', 'state' => 'Available',
        ])->assertSessionHasNoErrors();

        $this->assertSame('THERMOSTAT', $externalOrder->fresh()->item);
        $this->assertSame('qais amro', $externalOrder->fresh()->location);
    }
}
