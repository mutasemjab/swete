<?php

require __DIR__.'/setup-quotes.php';

foreach (['tenders.view', 'analyses.view', 'analyses.price_analyses.edit', 'analyses.price_analyses.create', 'x8.view'] as $name) {
    $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($name, 'web'));
}
$currency->update(['is_default' => true]);
$user->update(['name' => 'Quote Creator', 'phone' => '+962 7 1000 0000']);
$branch->update(['is_main' => true, 'quote_header_image1_path' => 'logo1.png', 'quote_header_image3_path' => 'logo3.png']);
foreach ([1, 3] as $slot) {
    \Illuminate\Support\Facades\Storage::put("logo{$slot}.png", \Illuminate\Http\UploadedFile::fake()->image('test.png', 40, 30)->get());
}
$material->update(['is_ciat' => true, 'name' => 'Cooling / Model / Technical']);
\App\Models\CiatDiscount::create(['material_id' => $material->id, 'discount_percent' => 10, 'min_profit_percent' => 5, 'created_by' => $user->id]);
\App\Models\AnalysisNote::create(['number' => 'N-72', 'title' => 'Warranty text']);
$status = \Illuminate\Support\Facades\DB::table('tender_statuses')->insertGetId(['name' => 'Open', 'code' => 'open']);
\Illuminate\Support\Facades\DB::table('tenders')->insert(['number' => 'T-19', 'entity_name' => 'Test', 'title' => 'Project',
    'party_id' => 1, 'submission_deadline' => '2027-01-01', 'status_id' => $status, 'created_by' => $user->id]);

$buyer = \App\Models\User::create(['name' => 'External buyer', 'email' => 'buyer@example.test',
    'password' => bcrypt('local-browser-test'), 'status' => true]);
$buyer->assignRole($role);
\App\Models\OrderResponsible::create(['channel' => 'internal', 'user_id' => $user->id]);
\App\Models\OrderResponsible::create(['channel' => 'external', 'user_id' => $buyer->id]);
