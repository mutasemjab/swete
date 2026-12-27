<?php

namespace Tests\Feature;

use App\Models\{Branch, Currency, Customer, Invoice, InvoiceType, Material, MaterialCategory, PriceQuote, Unit, User};
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class QuoteCustomerSelectionTest extends TestCase
{
    private User $user;
    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'activitylog.enabled' => false, 'app.url' => 'http://localhost']);
        DB::purge('sqlite');
        app('url')->forceRootUrl('http://localhost');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        $this->user = User::factory()->create(['status' => true]);
        foreach (['quotations.view', 'quotations.price_quotes.create', 'quotations.price_quotes.edit', 'quotations.price_quotes.convert_to_invoice'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $this->user->givePermissionTo($name);
        }
        $this->actingAs($this->user);
        $customer = Customer::create(['name' => 'عميل العرض', 'code' => 'Q-TEST']);
        $branch = Branch::create(['name' => 'مؤسسة الاختبار', 'name_en' => 'Test Engineering']);
        $currency = Currency::create(['name' => 'دينار', 'code' => 'JOD', 'exchange_rate' => 1]);
        Currency::create(['name' => 'Dollar', 'code' => 'USD', 'exchange_rate' => .71]);
        $unit = Unit::create(['name' => 'قطعة', 'symbol' => 'pcs']);
        $category = MaterialCategory::create(['name' => 'Test']);
        $material = Material::create(['code' => 'TEST-MATERIAL', 'name' => 'جهاز تبريد', 'name_en' => 'Cooling unit', 'unit_id' => $unit->id, 'category_id' => $category->id]);
        $this->payload = [
            'type' => 'quotation', 'customer_id' => $customer->id, 'branch_id' => $branch->id,
            'currency_id' => $currency->id, 'date' => '2026-12-23', 'discount_type' => 'percent', 'discount_value' => 10,
            'notes' => 'Customer visible notes', 'additional_terms' => "First custom term\nSecond custom term",
            'items' => [['material_id' => $material->id, 'unit_id' => $unit->id, 'quantity' => 2, 'unit_price' => 100, 'notes' => ['Technical specification']]],
            'installments' => [['description' => 'Deposit', 'percentage' => 30], ['description' => 'On completion', 'percentage' => 70]],
        ];
    }

    private function quote(array $changes = []): PriceQuote
    {
        $this->post(route('price-quotes.store'), array_replace($this->payload, $changes))->assertSessionHasNoErrors()->assertRedirect();
        return PriceQuote::where('is_current', true)->latest('id')->firstOrFail();
    }

    private function select(PriceQuote $quote, int $revision, string $selection = 'send')
    {
        return $this->post(route('price-quotes.customer-selection', $quote), ['version_number' => PriceQuote::findOrFail($revision)->number, 'selection' => $selection]);
    }

    public function test_selected_revision_remains_the_same_document_after_later_edits(): void
    {
        $quote = $this->quote();
        $this->select($quote, $quote->id)->assertSessionHasNoErrors();
        $this->select($quote, $quote->id, 'accept')->assertSessionHasNoErrors();
        $this->put(route('price-quotes.update', $quote), array_replace($this->payload, ['notes' => 'Revised terms']))->assertSessionHasNoErrors();
        $quote->refresh();
        $archive = $quote->versions()->firstOrFail();
        $this->assertSame($archive->id, $quote->customer_version_id);
        $this->assertSame($archive->id, $quote->accepted_version_id);
        $this->assertNull($archive->customer_version_id);
        $this->assertNull($archive->accepted_version_id);
        $this->assertSame('Customer visible notes', $archive->notes);
        $this->assertSame(2, $archive->installments()->count());
        $this->get(route('price-quotes.show', $quote))->assertOk()->assertSee($archive->number);
        $this->get(route('price-quotes.show', $archive))->assertOk();
        $this->put(route('price-quotes.update', $archive), $this->payload)->assertNotFound();
        $this->put(route('price-quotes.update', $quote), $this->payload)->assertSessionHasNoErrors();
        $this->assertSame($archive->id, $quote->fresh()->accepted_version_id);
    }

    public function test_only_one_sibling_option_is_accepted_and_choices_do_not_leak_to_new_options(): void
    {
        $first = $this->quote();
        $this->select($first, $first->id, 'accept')->assertSessionHasNoErrors();
        $this->post(route('price-quotes.add-option', $first))->assertRedirect();
        $second = PriceQuote::where('is_current', true)->latest('id')->firstOrFail();
        $this->assertNull($second->customer_version_id);
        $this->assertNull($second->accepted_version_id);
        $this->select($second, $second->id, 'accept')->assertSessionHasNoErrors();
        $this->assertNull($first->fresh()->accepted_version_id);
        $this->assertSame($second->id, $second->fresh()->accepted_version_id);
        $this->get(route('price-quotes.index'))->assertOk()->assertSee(__('quotations.accepted_option'));
        $this->select($second, $second->id, 'clear_accept')->assertSessionHasNoErrors();
        $this->assertNull($second->fresh()->accepted_version_id);
    }

    public function test_unrelated_revision_and_view_only_user_cannot_change_choices(): void
    {
        $first = $this->quote();
        $second = $this->quote();
        $this->select($first, $second->id)->assertSessionHasErrors('version_number');
        $viewer = User::factory()->create(['status' => true]);
        $viewer->givePermissionTo('quotations.view');
        $this->actingAs($viewer);
        $this->select($first, $first->id)->assertForbidden();
        $this->get(route('price-quotes.show', $first))->assertOk()->assertDontSee('name="selection"', false);
        $this->assertNull($first->fresh()->customer_version_id);
    }

    public function test_customer_cannot_change_after_a_revision_is_selected(): void
    {
        $quote = $this->quote();
        $other = Customer::create(['name' => 'Other', 'code' => 'OTHER']);
        $this->select($quote, $quote->id);
        $this->put(route('price-quotes.update', $quote), array_replace($this->payload, ['customer_id' => $other->id]))
            ->assertSessionHasErrors('customer_id');
        $this->assertSame(0, $quote->versions()->count());
    }

    public function test_a_selection_from_an_older_open_page_resolves_the_revision_by_number(): void
    {
        $quote = $this->quote();
        $numberOnOpenPage = $quote->number;
        $this->put(route('price-quotes.update', $quote), array_replace($this->payload, ['notes' => 'Changed in another tab']))->assertSessionHasNoErrors();
        $this->post(route('price-quotes.customer-selection', $quote), ['version_number' => $numberOnOpenPage, 'selection' => 'send'])->assertSessionHasNoErrors();
        $this->assertSame($numberOnOpenPage, $quote->fresh()->customerVersion->number);
        $this->assertSame('Customer visible notes', $quote->fresh()->customerVersion->notes);
    }

    public function test_mixed_currency_print_and_invoice_keep_the_selected_revision_amounts(): void
    {
        $items = $this->payload['items'];
        $items[0]['item_currency_id'] = 2;
        $quote = $this->quote(['items' => $items]);
        $this->assertSame('142.000', $quote->subtotal);
        $this->assertSame('127.800', $quote->total);
        $this->assertSame('0.7100', $quote->items->first()->item_currency_rate);
        $this->select($quote, $quote->id, 'accept');
        $this->put(route('price-quotes.update', $quote), $this->payload)->assertSessionHasNoErrors();
        $quote->refresh();
        $accepted = $quote->acceptedVersion;
        Currency::whereKey(2)->update(['exchange_rate' => .9]);
        foreach (['ar', 'en'] as $lang) {
            $this->get(route('price-quotes.print', [$accepted, 'lang' => $lang]))->assertOk()
                ->assertSee('71.000')->assertSee('142.000')->assertSee('127.800')
                ->assertSee('USD')->assertSee('Technical specification')->assertSee('Customer visible notes')
                ->assertSee('First custom term')->assertSee('38.340')->assertSee('89.460');
        }
        InvoiceType::create(['code' => 'SALE', 'name' => 'Sale', 'party_type' => 'customer']);
        $quote->update(['assigned_to' => $this->user->id]);
        $this->post(route('price-quotes.convert-to-invoice', $quote))->assertSessionHasNoErrors()->assertRedirect();
        $invoice = Invoice::firstOrFail();
        $this->assertSame('127.800', $invoice->total);
        $this->assertStringContainsString($accepted->number, $invoice->notes);
        $this->post(route('price-quotes.convert-to-invoice', $quote))->assertRedirect();
        $this->assertSame(1, Invoice::count());
        $this->select($quote, $quote->id, 'accept')->assertSessionHasErrors('version_number');
    }

    public function test_an_accountant_can_convert_a_quote_to_invoice_even_when_not_the_assignee(): void
    {
        InvoiceType::create(['code' => 'SALE', 'name' => 'Sale', 'party_type' => 'customer']);
        $quote = $this->quote();
        $otherEmployee = User::factory()->create(['status' => true]);
        $quote->update(['assigned_to' => $otherEmployee->id]);

        $accountant = User::factory()->create(['status' => true]);
        Permission::firstOrCreate(['name' => 'accounting.invoices.create', 'guard_name' => 'web']);
        $accountant->givePermissionTo('accounting.invoices.create');

        $this->actingAs($accountant)->post(route('price-quotes.convert-to-invoice', $quote))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, Invoice::count());
    }

    public function test_an_unrelated_employee_still_cannot_convert_a_quote_to_invoice(): void
    {
        InvoiceType::create(['code' => 'SALE', 'name' => 'Sale', 'party_type' => 'customer']);
        $quote = $this->quote();
        $otherEmployee = User::factory()->create(['status' => true]);
        $quote->update(['assigned_to' => $otherEmployee->id]);

        $stranger = User::factory()->create(['status' => true]);
        Permission::firstOrCreate(['name' => 'quotations.price_quotes.convert_to_invoice', 'guard_name' => 'web']);
        $stranger->givePermissionTo('quotations.price_quotes.convert_to_invoice');

        $this->actingAs($stranger)->post(route('price-quotes.convert-to-invoice', $quote))->assertForbidden();
        $this->assertSame(0, Invoice::count());
    }

    public function test_invalid_exchange_rate_does_not_create_partial_quotes(): void
    {
        $items = $this->payload['items'];
        $items[0] += ['item_currency_id' => 2, 'item_currency_rate' => 0];
        $this->post(route('price-quotes.store'), array_replace($this->payload, ['items' => $items]))->assertSessionHasErrors('items.0.item_currency_rate');
        $this->assertSame(0, PriceQuote::count());
    }

    public function test_tender_and_standalone_numbering_cannot_reuse_a_revision_chain(): void
    {
        $first = $this->quote();
        $status = \App\Models\TenderStatus::create(['code' => 'open', 'name' => 'Open']);
        $tender = \App\Models\Tender::create(['number' => 'TND-'.now()->year.'-00001', 'title' => 'Test tender',
            'entity_name' => 'Client', 'submission_deadline' => '2026-12-31', 'status_id' => $status->id,
            'party_id' => $this->payload['customer_id'], 'created_by' => $this->user->id]);
        $second = $this->quote(['tender_id' => $tender->id]);
        $this->assertNotSame($first->number, $second->number);
        $this->assertSame(1, $second->tender_sequence);
        $this->post(route('price-quotes.add-option', $second))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(3, PriceQuote::where('is_current', true)->count());
    }
}
