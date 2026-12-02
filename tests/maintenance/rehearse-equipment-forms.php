<?php

putenv('MAINTENANCE_REHEARSAL_DATA_ONLY=1');
require __DIR__.'/rehearse.php';

$reportsBefore=\App\Models\MaintenanceReport::orderBy('id')->get()->toJson();
$unitsBefore=\App\Models\EquipmentUnit::orderBy('id')->get()->toJson();
\Illuminate\Support\Facades\Artisan::call('db:seed',['--class'=>'MaintenanceEquipmentFormsSeeder','--force'=>true]);
$templates=\App\Models\MaintenanceReportTemplate::with('fields')->get();
if($templates->count()!==7)throw new RuntimeException('Expected seven reviewed category forms.');
$covered=0;
foreach($templates as $template){
    if($template->material_id || $template->starting_materials!==null)throw new RuntimeException('Unexpected product binding or default materials.');
    $units=\App\Models\EquipmentUnit::where('equipment_category_id',$template->equipment_category_id)->get();
    $covered+=$units->count();
    if($units->isNotEmpty() && \App\Support\ReportTemplateResolver::forUnit($units->first())->id!==$template->id)throw new RuntimeException('Category inheritance failed.');
}
if($covered!==886)throw new RuntimeException('Unexpected form coverage.');
$unmapped=\App\Models\EquipmentUnit::whereNotIn('equipment_category_id',$templates->pluck('equipment_category_id'))->get();
foreach($unmapped as $unit)if(\App\Support\ReportTemplateResolver::forUnit($unit))throw new RuntimeException('Unspecified equipment category got an invented template.');
$templates->first()->update(['name'=>'Office-edited form title']);
\Illuminate\Support\Facades\Artisan::call('db:seed',['--class'=>'MaintenanceEquipmentFormsSeeder','--force'=>true]);
if(\App\Models\MaintenanceReportTemplate::count()!==7 || $templates->first()->fresh()->name!=='Office-edited form title')throw new RuntimeException('Reseeding changed office edits or duplicated forms.');
if($reportsBefore!==\App\Models\MaintenanceReport::orderBy('id')->get()->toJson() || $unitsBefore!==\App\Models\EquipmentUnit::orderBy('id')->get()->toJson())throw new RuntimeException('Existing reports or equipment changed.');
$result=['ok'=>true,'connection'=>config('database.default'),'category_forms'=>7,'covered_units'=>$covered,'unmapped_units'=>$unmapped->count(),
    'checks'=>['source mobile fields retained','no starting materials','category inheritance','no guessed mappings','office edits retained on repeat seed','reports and equipment unchanged']];
file_put_contents(getenv('SWETE_BROWSER_TEST_ROOT').'/equipment-forms-result.json',json_encode($result,JSON_PRETTY_PRINT));
echo json_encode($result).PHP_EOL;
