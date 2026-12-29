<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenders\PriceAnalysisController;
use App\Models\Currency;
use App\Models\PriceAnalysis;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PriceAnalysisCurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'activitylog.enabled' => false]);
        DB::purge('sqlite');
        Schema::create('users', fn (Blueprint $table) => $table->id());
        Schema::create('materials', fn (Blueprint $table) => $table->id());
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->decimal('ciat_tax_rate', 5, 2);
        });
        Schema::create('ciat_discounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id');
            $table->decimal('discount_percent', 5, 2);
            $table->decimal('min_profit_percent', 5, 2);
        });
        foreach ([
            '2026_08_20_000003_create_currencies_table.php',
            '2026_09_05_070002_create_price_analyses_table.php',
            '2026_09_05_070003_create_price_analysis_items_table.php',
            '2026_12_04_120001_add_currency_id_to_price_analyses_table.php',
            '2026_12_13_120001_add_item_currency_to_price_analysis_items_table.php',
            '2026_12_13_120002_add_shipping_in_currency_to_price_analysis_items_table.php',
            '2026_12_29_100001_add_analysis_notes_and_shipping_currency.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        DB::table('users')->insert(['id' => 1]);
        DB::table('materials')->insert(['id' => 1]);
        DB::table('branches')->insert(['id' => 1, 'ciat_tax_rate' => 16]);
        DB::table('ciat_discounts')->insert(['id' => 1, 'material_id' => 1, 'discount_percent' => 20, 'min_profit_percent' => 5]);
        foreach ([['JOD', 1], ['USD', 0.71], ['EUR', 0.77]] as [$code, $rate]) {
            Currency::create(['name' => $code, 'code' => $code, 'exchange_rate' => $rate, 'is_default' => $code === 'JOD']);
        }
    }

    public function test_mixed_currencies_convert_ciat_and_warehouse_prices_before_shipping_and_tax(): void
    {
        $analysis = $this->store([
            $this->item(['item_currency_id' => 1]),
            $this->item(['source_type' => 'ciat', 'ciat_discount_id' => 1, 'ciat_model' => 'CIAT-1', 'item_currency_id' => 2]),
            $this->item(['item_currency_id' => 3]),
        ], ['currency_id' => 2, 'jd_rate' => 0.71]);
        $items = $analysis->items;
        $this->assertSame('1.0000', $items[0]->item_currency_rate);
        $this->assertSame('0.7100', $items[1]->item_currency_rate);
        $this->assertSame('0.7700', $items[2]->item_currency_rate);
        $this->assertSame('110.000', $items[0]->to_jd);
        $this->assertSame('84.000', $items[1]->cost);
        $this->assertSame('92.400', $items[1]->price);
        $this->assertSame('65.604', $items[1]->to_jd);
        $this->assertSame('84.700', $items[2]->to_jd);
        $this->assertSame('3.550', $items[0]->shipping);
        $this->assertSame('5.000', $items[0]->shipping_in_currency);
        $this->assertEqualsWithDelta(531.258, $analysis->subtotal, 0.00001);
        $this->assertEqualsWithDelta(748.252, $analysis->subtotal_in_currency, 0.00001);
        $this->assertEqualsWithDelta(867.972, $analysis->total_with_tax_in_currency, 0.00001);
    }

    public function test_lines_without_a_currency_keep_the_analysis_rate_on_creation_and_edit(): void
    {
        $analysis = $this->store([$this->item()]);
        $this->assertNull($analysis->items[0]->item_currency_id);
        $this->assertNull($analysis->items[0]->item_currency_rate);
        $this->assertSame('90.200', $analysis->items[0]->to_jd);

        (new PriceAnalysisController)->update($this->request([$this->item(['item_currency_rate' => 0.71])], ['jd_rate' => 0.9]), $analysis);
        $analysis->refresh();
        $this->assertNull($analysis->items[0]->item_currency_rate);
        $this->assertSame('99.000', $analysis->items[0]->to_jd);
        $this->assertSame('90.200', $analysis->versions->first()->items[0]->to_jd);
    }

    public function test_saved_item_rates_survive_catalog_changes_and_are_archived_with_their_currency(): void
    {
        $original = $this->item(['item_currency_id' => 2, 'item_currency_rate' => 0.7]);
        $analysis = $this->store([$original]);
        Currency::findOrFail(2)->update(['exchange_rate' => 0.75]);
        (new PriceAnalysisController)->update($this->request([$original]), $analysis);
        $analysis->refresh();
        $this->assertSame('77.000', $analysis->items[0]->to_jd);
        $this->assertSame('0.7000', $analysis->items[0]->item_currency_rate);

        (new PriceAnalysisController)->update($this->request([$this->item(['item_currency_id' => 3])]), $analysis);
        $analysis->refresh();
        $this->assertSame('EUR', $analysis->items[0]->itemCurrency->code);
        $this->assertSame('90.200', $analysis->items[0]->to_jd);
        foreach ($analysis->versions as $archive) {
            $this->assertSame('USD', $archive->items[0]->itemCurrency->code);
            $this->assertSame('0.7000', $archive->items[0]->item_currency_rate);
            $this->assertSame('77.000', $archive->items[0]->to_jd);
        }
    }

    /** @dataProvider invalidCurrencyInputs */
    public function test_invalid_currency_input_is_rejected_before_saving(array $input, string $field): void
    {
        try {
            $this->store([$this->item($input)]);
            $this->fail('Invalid currency input was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.'.$field, $exception->errors());
            $this->assertSame(0, PriceAnalysis::count());
        }
    }

    public function invalidCurrencyInputs(): array
    {
        return [
            'unknown currency' => [['item_currency_id' => 999], 'item_currency_id'],
            'zero rate' => [['item_currency_id' => 2, 'item_currency_rate' => 0], 'item_currency_rate'],
            'negative rate' => [['item_currency_id' => 2, 'item_currency_rate' => -1], 'item_currency_rate'],
            'nonnumeric rate' => [['item_currency_id' => 2, 'item_currency_rate' => 'invalid'], 'item_currency_rate'],
            'excess precision' => [['item_currency_id' => 2, 'item_currency_rate' => 0.71001], 'item_currency_rate'],
        ];
    }

    public function test_currency_with_zero_catalog_rate_is_rejected(): void
    {
        Currency::findOrFail(2)->update(['exchange_rate' => 0]);
        $this->expectException(ValidationException::class);
        $this->store([$this->item(['item_currency_id' => 2])]);
    }

    public function test_usd_shipping_and_totals_survive_save_edit_and_rate_changes(): void
    {
        $item = $this->item(['item_currency_id' => 2, 'item_currency_rate' => 0.7, 'quantity' => 1, 'shipping' => 0.002]);
        $analysis = $this->store([$item], ['currency_id' => 2, 'jd_rate' => 0.71]);
        $amounts = $analysis->items[0]->amountsInCurrency(0.71, 2);
        $this->assertSame(110.0, $amounts['price']);
        $this->assertSame(0.002, $amounts['shipping']);
        $this->assertEqualsWithDelta(110.002, $analysis->subtotal_in_currency, 0.00001);
        $this->assertEqualsWithDelta(127.602, $analysis->total_with_tax_in_currency, 0.00001);

        $analysis->setRelation('linked', null);
        $this->assertStringContainsString('"shipping":0.002', $this->renderForm($analysis));
        $analysis->unsetRelation('linked');
        Currency::findOrFail(2)->update(['exchange_rate' => 0.8]);
        $this->assertEqualsWithDelta(110.002, $analysis->fresh()->subtotal_in_currency, 0.00001);

        (new PriceAnalysisController)->update($this->request([$item], ['currency_id' => 2, 'jd_rate' => 0.71]), $analysis);
        $analysis->refresh();
        $this->assertSame('0.002', $analysis->items[0]->shipping_in_currency);
        $this->assertSame('0.002', $analysis->versions->first()->items[0]->shipping_in_currency);
        $analysis->with_tax = false;
        $this->assertEqualsWithDelta(110.002, $analysis->total_with_tax_in_currency, 0.00001);
    }

    public function test_legacy_jod_shipping_is_converted_when_opening_a_usd_analysis(): void
    {
        $analysis = $this->store([$this->item(['item_currency_id' => 2])], ['currency_id' => 2, 'jd_rate' => 0.71]);
        $analysis->items[0]->update(['shipping' => 7.1, 'shipping_in_currency' => null]);
        $analysis->refresh();
        $this->assertSame(10.0, $analysis->items[0]->amountsInCurrency(0.71, 2)['shipping']);
        $this->assertEqualsWithDelta(230.0, $analysis->subtotal_in_currency, 0.00001);
        $analysis->setRelation('linked', null);
        $this->assertStringContainsString('"shipping":10', $this->renderForm($analysis));
    }

    public function test_saved_analysis_displays_shipping_and_totals_in_usd(): void
    {
        $analysis = $this->store([$this->item(['item_currency_id' => 2, 'quantity' => 1, 'shipping' => 10])], ['currency_id' => 2, 'jd_rate' => 0.71]);
        $analysis->setRelation('linked', null)->setRelation('branch', null)->setRelation('versions', collect());
        $analysis->items[0]->setRelation('material', null);
        // Render the actual page content without the unrelated navigation/authentication layout.
        $source = str_replace("@extends('layouts.app')", '', file_get_contents(resource_path('views/tenders/price-analyses/show.blade.php')));
        $html = Blade::render($source."\n@yield('content')", ['analysis' => $analysis, 'backUrl' => '/price-analyses']);
        $this->assertStringContainsString(__('tenders.analysis_item_shipping').' (USD)', $html);
        $this->assertStringContainsString('120.000 USD', $html);
        $this->assertStringContainsString('139.200 USD', $html);
        $this->assertStringNotContainsString('(JOD)', $html);
    }

    public function test_form_keeps_saved_rates_and_validation_input_and_defaults_new_rows_to_jod(): void
    {
        $html = $this->renderForm();
        $this->assertStringContainsString('defaultItemCurrencyId: \'1\'', $html);
        $this->assertStringContainsString('"item_currency_id":"1","item_currency_rate":1', $html);
        $this->assertStringContainsString('items[${index}][item_currency_id]', $html);

        $analysis = $this->store([$this->item(['item_currency_id' => 2, 'item_currency_rate' => 0.7])]);
        Currency::findOrFail(2)->update(['exchange_rate' => 0.75]);
        $analysis->setRelation('linked', null);
        $this->assertStringContainsString('"item_currency_id":"2","item_currency_rate":0.7', $this->renderForm($analysis));

        app('request')->setLaravelSession(session()->driver());
        session()->flashInput(['items' => [$this->item(['item_currency_id' => '3', 'item_currency_rate' => '0.76'])]]);
        $this->assertStringContainsString('"item_currency_id":"3","item_currency_rate":"0.76"', $this->renderForm($analysis));
    }

    private function renderForm(?PriceAnalysis $analysis = null): string
    {
        return html_entity_decode(view('tenders.price-analyses._form', [
            'analysis' => $analysis,
            'branches' => collect(), 'currencies' => Currency::all(), 'ciatDiscounts' => collect(),
            'materials' => collect(), 'materialCategories' => collect(), 'units' => collect(),
            'errors' => new ViewErrorBag,
        ])->render(), ENT_QUOTES, 'UTF-8');
    }

    private function store(array $items, array $overrides = []): PriceAnalysis
    {
        (new PriceAnalysisController)->store($this->request($items, $overrides));

        return PriceAnalysis::where('is_current', true)->latest('id')->firstOrFail();
    }

    private function request(array $items, array $overrides = []): Request
    {
        $request = Request::create('/price-analyses', 'POST', array_merge([
            'branch_id' => 1, 'currency_id' => 3, 'jd_rate' => 0.82, 'with_tax' => 1,
            'linked_type' => 'price_quote', 'linked_id' => 1, 'items' => $items,
        ], $overrides));
        $request->setUserResolver(fn () => (new User)->forceFill(['id' => 1]));

        return $request;
    }

    private function item(array $overrides = []): array
    {
        return array_merge([
            'source_type' => 'warehouse', 'material_id' => 1, 'quantity' => 2,
            'list_price' => 100, 'profit_percent' => 10, 'shipping' => 5,
        ], $overrides);
    }

    public function test_shipping_uses_its_own_exchange_rate_and_survives_a_catalog_change(): void
    {
        $input = $this->item(['item_currency_id' => 1, 'shipping_currency_id' => 3, 'shipping' => 10]);
        $analysis = $this->store([$input], ['currency_id' => 2, 'jd_rate' => 0.71]);
        $line = $analysis->items->first();
        $this->assertSame('10.000', $line->shipping_amount);
        $this->assertSame('7.700', $line->shipping);
        $this->assertSame('10.845', $line->shipping_in_currency);
        $this->assertEqualsWithDelta(227.7, $analysis->subtotal, 0.0001);
        Currency::find(3)->update(['exchange_rate' => 0.9]);
        $input += ['id' => $line->id, 'shipping_currency_rate' => $line->shipping_currency_rate];
        (new PriceAnalysisController)->update($this->request([$input], ['currency_id' => 2, 'jd_rate' => 0.71]), $analysis);
        $this->assertSame('7.700', $line->fresh()->shipping);
        $this->assertSame('0.7700', $analysis->versions()->first()->items[0]->shipping_currency_rate);
        $this->expectException(ValidationException::class);
        $this->store([$this->item(['shipping_currency_id' => 2, 'shipping_currency_rate' => 0])]);
    }
}
