<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\MaterialOrderTicket;
use App\Models\OrderResponsible;
use App\Models\PriceAnalysis;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\X8;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TenderWorkflowTest extends TestCase
{
    private User $author;
    private User $internal;
    private User $external;
    private Material $material;
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'activitylog.enabled' => false, 'app.url' => 'http://localhost',
            'filesystems.default' => 'public', 'filesystems.disks.bunnycdn.pull_zone' => null,
        ]);
        DB::purge('sqlite');
        app('url')->forceRootUrl('http://localhost');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        Storage::fake('public');
        $this->author = User::factory()->create(['status' => true]);
        $this->internal = User::factory()->create(['status' => true]);
        $this->external = User::factory()->create(['status' => true]);
        foreach (['analyses.view', 'analyses.price_analyses.create', 'analyses.price_analyses.edit',
            'x8.view', 'x8.approve', 'material_orders.view', 'tenders.view', 'tenders.purchase_request_reminders.create',
            'settings.purchase_request_reminder_recipients.edit', 'projects_under_review.view', 'quotations.view', 'quotations.price_quotes.create'] as $name) {
            $this->author->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        $this->external->givePermissionTo(Permission::findOrCreate('external_purchases.purchase_requests.create', 'web'));
        $this->actingAs($this->author)->put(route('settings.purchase-request-reminder-recipients.update'), [
            'internal' => $this->internal->id, 'external' => $this->external->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->internal->id, OrderResponsible::userId('internal'));
        $this->branch = Branch::create(['name' => 'Branch', 'ciat_tax_rate' => 16]);
        $this->material = Material::create(['name' => 'Item', 'code' => 'MAT',
            'unit_id' => Unit::create(['name' => 'Unit', 'symbol' => 'pc'])->id,
            'category_id' => MaterialCategory::create(['name' => 'Test'])->id]);
    }

    public function test_tender_displays_only_requested_current_x8_items_and_one_action_across_analyses(): void
    {
        $status = DB::table('tender_statuses')->insertGetId(['name' => 'Open', 'code' => 'open']);
        $tender = DB::table('tenders')->insertGetId(['number' => 'T-X8', 'entity_name' => 'Company', 'title' => 'Test project',
            'submission_deadline' => '2027-01-01', 'status_id' => $status, 'created_by' => $this->author->id]);
        $currency = Currency::create(['name' => 'JOD', 'code' => 'JOD', 'exchange_rate' => 1]);
        $line = ['source_type' => 'warehouse', 'material_id' => $this->material->id, 'quantity' => 1,
            'profit_percent' => 10, 'shipping' => 4];
        foreach ([47859, 22222] as $price) {
            $this->post(route('price-analyses.store'), [
                'branch_id' => $this->branch->id, 'currency_id' => $currency->id, 'jd_rate' => 1,
                'linked_type' => 'tender', 'linked_id' => $tender,
                'items' => [$line + ['list_price' => $price], $line + ['list_price' => 98765]],
            ])->assertSessionHasNoErrors();
        }
        [$first, $second] = PriceAnalysis::orderBy('id')->get();
        // Older releases could allocate a header without any submitted rows.
        X8::create(['number' => X8::nextNumber(), 'price_analysis_id' => $second->id, 'created_by' => $this->author->id]);
        $show = function () use ($tender) {
            $page = $this->get(route('tenders.show', $tender))->assertOk()
                ->assertDontSee('98,765.000')->assertDontSee(__('x8.not_requested'));
            $this->assertSame(1, substr_count($page->getContent(), 'id="tender-x8"'));

            return $page;
        };
        $show()->assertDontSee('id="tender-x8-items"', false)->assertDontSee('47,859.000')->assertDontSee('22,222.000');
        $save = function ($analysis, $version, $discount) {
            $this->post(route('price-analyses.x8.save', $analysis), [
                'version' => $version, 'analysis_version' => 1, 'x8' => [[
                    'price_analysis_item_id' => $analysis->items->first()->id, 'required_discount_percent' => $discount,
                    'notes' => ['Selected row '.$discount],
                ]],
            ])->assertSessionHasNoErrors();
        };
        $save($first, 0, 15);
        $show()->assertSee('47,859.000')->assertSee('Selected row 15')->assertDontSee('22,222.000')
            ->assertSee(route('price-analyses.x8.show', $first))->assertDontSee(route('price-analyses.x8.show', $second))
            ->assertDontSee('id="tender-x8-options"', false);
        $save($first, 1, 20);
        $save($second, 0, 25);
        $show()->assertSee('id="tender-x8-options"', false)
            ->assertSee(route('price-analyses.x8.show', $first))->assertSee(route('price-analyses.x8.show', $second))
            ->assertSee('47,859.000')->assertSee('22,222.000')
            ->assertSee('Selected row 20')->assertSee('Selected row 25')->assertDontSee('Selected row 15');
    }

    public function test_manual_x8_selection_authorization_history_and_prices(): void
    {
        $this->get(route('analysis-notes.index'))->assertOk();
        $this->post(route('analysis-notes.store'), ['number' => 'N-07', 'title' => 'Long warranty'])->assertSessionHasNoErrors();
        $this->post(route('analysis-notes.store'), ['number' => 'N-08', 'title' => 'Free installation'])->assertSessionHasNoErrors();
        $status = DB::table('tender_statuses')->insertGetId(['name' => 'Open', 'code' => 'open']);
        $tender = DB::table('tenders')->insertGetId(['number' => 'T-19', 'entity_name' => 'Test', 'title' => 'Project',
            'submission_deadline' => '2027-01-01', 'status_id' => $status, 'created_by' => $this->author->id]);
        $line = ['source_type' => 'warehouse', 'material_id' => $this->material->id, 'quantity' => 2,
            'list_price' => 100, 'profit_percent' => 10, 'shipping' => 4];
        $payload = ['branch_id' => $this->branch->id, 'currency_id' => Currency::create(['name' => 'JOD', 'code' => 'JOD', 'exchange_rate' => 1])->id,
            'jd_rate' => 1, 'with_tax' => 1, 'linked_type' => 'tender', 'linked_id' => $tender,
            'items' => [$line + ['note_numbers' => ['N-07', 'N-08']], $line]];
        $this->post(route('price-analyses.store'), $payload)->assertSessionHasNoErrors();
        $analysis = PriceAnalysis::sole();
        [$first, $second] = $analysis->items;
        $total = $analysis->total_with_tax;
        $this->assertCount(2, $first->analysis_notes);
        $this->assertDatabaseCount('x8', 0);
        $this->get(route('project-reviews.index'))->assertOk()->assertDontSee(__('x8.pending_section'));
        $this->get(route('x8.create'))->assertOk()->assertSee($analysis->number);
        $this->get(route('price-analyses.x8.edit', $analysis))->assertOk()->assertSee('Long warranty')->assertSee('Free installation');
        $this->get(route('price-quotes.create', ['tender_id' => $tender]))->assertOk()->assertSee('Long warranty')->assertSee('Free installation')->assertDontSee('N-07');
        $save = route('price-analyses.x8.save', $analysis);
        $row = ['price_analysis_item_id' => $first->id, 'required_discount_percent' => 30, 'notes' => ['One', 'Two']];
        $data = ['version' => 0, 'analysis_version' => 1, 'x8' => [$row]];
        $data['x8'][0]['file'] = UploadedFile::fake()->image('spec.png');
        $this->post($save, $data)->assertSessionHasErrors('x8.0.attachment_name');
        $this->assertDatabaseCount('x8', 0);
        $data['x8'][0]['attachment_name'] = 'Specs';
        $this->post($save, $data)->assertSessionHasNoErrors();
        $header = X8::sole();
        $entry = $header->items()->sole();
        $this->assertSame($first->id, $entry->price_analysis_item_id);
        Storage::disk('public')->assertExists($entry->attachment_path);
        $this->get(route('price-analyses.x8.show', $analysis))->assertOk()->assertSee('Specs');
        $this->get(route('project-reviews.index'))->assertOk()->assertSee('Specs');
        $decision = ['version' => 1, 'x8_item_id' => $entry->id, 'granted_discount_percent' => 12.5];
        $this->post(route('x8.approve', $first), $decision)->assertForbidden();
        $this->actingAs($this->external)->get(route('x8.show', $header))->assertOk()->assertSee('Long warranty')->assertSee('Specs');
        $this->post(route('x8.reject', $second), $decision)->assertNotFound();
        $this->post(route('x8.reject', $first), $decision)->assertSessionHasNoErrors();
        $this->assertSame('rejected', $entry->refresh()->approval_status);
        $this->assertSame('30.00', $entry->required_discount_percent);
        $this->assertSame('12.50', $entry->granted_discount_percent);
        $this->assertEquals($total, $analysis->fresh()->total_with_tax);
        $this->get(route('x8.show', $header->versions()->sole()))->assertOk()->assertSee('Specs')->assertDontSee('12.50%');
        $this->actingAs($this->author)->get(route('tenders.show', $tender))->assertOk()->assertSee('12.50%');
        $this->get(route('price-analyses.show', $analysis))->assertOk()->assertSee('12.50%');
        $payload['items'][0]['id'] = $first->id;
        $payload['items'][1]['id'] = $second->id;
        $this->put(route('price-analyses.update', $analysis), $payload)->assertSessionHasNoErrors();
        $this->assertSame($entry->id, $first->fresh()->x8->id);
        $this->post($save, ['analysis_version' => 2, 'version' => 2, 'x8' => [$row, [
            'price_analysis_item_id' => $second->id, 'required_discount_percent' => 22,
        ]]])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $entry->fresh()->approval_status);
        $this->assertSame(2, $header->items()->count());
        $this->actingAs($this->external)->post(route('x8.approve', $second), [
            'version' => 3, 'x8_item_id' => $second->fresh()->x8->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('approved', $second->fresh()->x8->approval_status);
        $this->assertEquals($total, $analysis->fresh()->total_with_tax);
    }

    public function test_routed_notifications_reach_the_assignee_and_the_specified_viewers_only(): void
    {
        $observer = User::factory()->create(['status' => true]);
        $warehouse = User::factory()->create(['status' => true]);
        $warehouse->givePermissionTo(Permission::findOrCreate('warehouse.view', 'web'));
        $this->post(route('material-order-tickets.store'), [
            'description' => 'Spare parts', 'channel' => 'external',
            'visible_user_ids' => [$observer->id, $this->external->id],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('maintenance_notifications', ['user_id' => $observer->id, 'kind' => 'material_order_ticket_created']);
        $this->assertDatabaseHas('maintenance_notifications', ['user_id' => $this->external->id, 'kind' => 'material_routed']);
        $this->assertDatabaseMissing('maintenance_notifications', ['user_id' => $this->external->id, 'kind' => 'material_order_ticket_created']);
        $this->patch(route('material-order-tickets.visibility.update', MaterialOrderTicket::sole()), [
            'visible_user_ids' => [$observer->id, $this->internal->id],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('maintenance_notifications', ['user_id' => $this->internal->id, 'kind' => 'material_order_ticket_created']);
        $this->assertDatabaseMissing('maintenance_notifications', ['user_id' => $warehouse->id]);
    }

    public function test_routed_ticket_only_moves_selected_lines_in_both_directions(): void
    {
        $item = ['material_id' => $this->material->id];
        $this->post(route('material-order-tickets.store'), ['channel' => 'internal',
            'items' => [$item + ['quantity' => 2], $item + ['quantity' => 5]]])->assertSessionHasNoErrors();
        $ticket = MaterialOrderTicket::sole();
        [$first, $second] = $ticket->items;
        $this->assertDatabaseHas('maintenance_notifications', ['user_id' => $this->internal->id, 'kind' => 'material_routed']);
        $url = route('material-order-tickets.transfer', $ticket);
        $out = ['channel' => 'external', 'item_ids' => [$first->id]];
        $this->post($url, $out)->assertForbidden();
        $this->actingAs($this->internal)->get(route('material-order-tickets.show', $ticket))->assertOk()->assertSee('item_ids[]');
        $this->post($url, $out)->assertSessionHasNoErrors();
        $this->post($url, ['channel' => 'external', 'item_ids' => [$first->id, $second->id]])->assertSessionHasErrors('item_ids');
        $this->assertSame('internal', $second->fresh()->channel);
        $this->assertSame('external', $first->fresh()->channel);
        $this->actingAs($this->external)->get(route('material-order-tickets.show', $ticket))->assertOk();
        $this->post($url, ['channel' => 'internal', 'item_ids' => [$first->id]])->assertSessionHasNoErrors();
        $this->assertSame('internal', $first->fresh()->channel);
        $this->assertDatabaseCount('material_order_transfers', 2);
        $this->assertDatabaseCount('material_order_ticket_items', 2);
        $this->assertDatabaseCount('external_material_order_tickets', 0);
        $this->get(route('material-order-tickets.show', $ticket))->assertForbidden();
    }

    public function test_project_request_converts_only_external_lines_with_attachments(): void
    {
        $project = Project::create(['number' => 'P01', 'title' => 'Project', 'created_by' => $this->author->id]);
        $line = ['material_id' => $this->material->id, 'features' => ['Specs'], 'ercd' => 'ERCD', 'unit_price' => 22];
        $this->post(route('purchase-request-reminders.store'), [
            'channel' => 'external', 'project_id' => $project->id, 'items' => [$line + ['quantity' => 2], $line + ['quantity' => 8]],
            'attachments' => [['file' => UploadedFile::fake()->image('order.png')]],
        ])->assertSessionHasNoErrors();
        $ticket = MaterialOrderTicket::sole();
        $this->assertSame($project->id, $ticket->project_id);
        $this->get(route('purchase-request-reminders.show', $ticket->reminder))->assertOk();
        $this->actingAs($this->external)->post(route('material-order-tickets.transfer', $ticket), [
            'channel' => 'internal', 'item_ids' => [$ticket->items[1]->id],
        ])->assertSessionHasNoErrors();
        $this->get(route('purchase-requests.create', ['ticket_id' => $ticket->id]))->assertOk()->assertSee('Specs');
        $payload = ['ticket_id' => $ticket->id, 'project_id' => $project->id, 'date' => '2026-12-29',
            'supplier_id' => Supplier::create(['name' => 'Supplier', 'code' => 'S01'])->id,
            'branch_id' => $this->branch->id, 'items' => [$line + ['quantity' => 2]]];
        $this->post(route('purchase-requests.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('open', $ticket->fresh()->status);
        $this->assertSame('pending', $ticket->reminder->fresh()->status);
        $this->assertNotNull($ticket->items[0]->fresh()->purchase_request_id);
        $this->assertNull($ticket->items[1]->fresh()->purchase_request_id);
        $this->assertDatabaseCount('purchase_request_attachments', 1);
        $this->post(route('purchase-requests.store'), $payload)->assertSessionHasErrors('items');
        $this->assertDatabaseCount('purchase_requests', 1);
        $this->internal->givePermissionTo(Permission::findOrCreate('warehouse.purchase_orders.create', 'web'));
        $warehouse = \App\Models\Warehouse::create(['branch_id' => $this->branch->id, 'name' => 'Warehouse', 'is_main' => true, 'status' => true]);
        $payload['warehouse_id'] = $warehouse->id;
        $this->actingAs($this->internal)->post(route('purchase-orders.store'), $payload)->assertSessionHasErrors('items');
        $payload['items'][0]['quantity'] = 8;
        $this->post(route('purchase-orders.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('converted', $ticket->fresh()->status);
        $this->assertSame('fulfilled', $ticket->reminder->fresh()->status);
        $this->assertNotNull($ticket->items[1]->fresh()->purchase_order_id);
        $this->assertNull($ticket->items[0]->fresh()->purchase_order_id);
        $this->post(route('material-order-tickets.transfer', $ticket), ['item_ids' => [$ticket->items[1]->id], 'channel' => 'external'])->assertSessionHasErrors('item_ids');
    }
}
