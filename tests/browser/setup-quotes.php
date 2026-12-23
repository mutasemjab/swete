<?php
require __DIR__.'/setup.php';
$user = \App\Models\User::first();
foreach (['quotations.view', 'quotations.price_quotes.edit', 'quotations.price_quotes.create', 'maintenance.view'] as $name) {
    $user->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
}
$branch = \App\Models\Branch::create(['name' => 'مؤسسة علاء الدين السويطي الهندسية', 'name_en' => 'Aladdin Sweiti Engineering Est.',
    'phone' => '+962 6 585 5959', 'address_line1' => 'عمّان، الأردن', 'address_line1_en' => 'Amman, Jordan']);
$currency = \App\Models\Currency::create(['name' => 'دينار أردني', 'code' => 'JOD', 'exchange_rate' => 1]);
$dollar = \App\Models\Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'exchange_rate' => .71]);
$unit = \App\Models\Unit::create(['name' => 'قطعة', 'name_en' => 'Piece', 'symbol' => 'pcs']);
$category = \App\Models\MaterialCategory::create(['name' => 'Equipment']);
$quote = \App\Models\PriceQuote::create(['number' => 'PQ-BROWSER-R0', 'customer_id' => 1, 'date' => '2026-12-23',
    'branch_id' => $branch->id, 'currency_id' => $currency->id, 'currency_rate' => 1, 'created_by' => $user->id,
    'version' => 1, 'is_current' => true, 'validity_weeks' => 4, 'option_group' => 'browser-options',
    'discount_type' => 'percent', 'discount_value' => 5, 'notes' => 'Original customer notes / ملاحظات العميل الأصلية',
    'additional_terms' => "Installation included / التركيب مشمول\nDelivery by appointment / التسليم بالتنسيق مع العميل"]);
foreach (range(1, 24) as $i) {
    $material = \App\Models\Material::create(['code' => 'ITEM-'.str_pad($i, 2, '0', STR_PAD_LEFT), 'name' => 'وحدة تكييف عالية الكفاءة '.$i,
        'name_en' => 'High efficiency air conditioning unit '.$i, 'unit_id' => $unit->id, 'category_id' => $category->id]);
    $quote->items()->create(['material_id' => $material->id, 'unit_id' => $unit->id, 'quantity' => 2,
        'unit_price' => 100 + $i, 'total' => (100 + $i)*2, 'item_currency_id' => $i % 2 ? $dollar->id : null,
        'item_currency_rate' => $i % 2 ? .71 : null,
        'notes' => ['Inverter compressor / ضاغط إنفرتر', 'Includes commissioning and operation checks / يشمل التشغيل والفحص']]);
}
$quote->installments()->create(['description' => 'Advance / دفعة مقدمة', 'percentage' => 30, 'sort_order' => 0]);
$quote->installments()->create(['description' => 'Upon delivery / عند التسليم', 'percentage' => 70, 'sort_order' => 1]);
$quote->recalculateTotals();
$archive = \Illuminate\Support\Facades\DB::transaction(fn () => $quote->archiveCurrentVersion());
$quote->update(['notes' => 'Updated customer notes']);
file_put_contents(getenv('SWETE_BROWSER_TEST_ROOT').'/quote-fixture.json', json_encode(['id' => $quote->id, 'archive' => $archive->id, 'archive_number' => $archive->number, 'total' => $quote->total]));
echo "Quotation browser fixtures ready.\n";
