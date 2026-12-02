<?php

require __DIR__.'/setup.php';
$user=\App\Models\User::first();
foreach(['maintenance.view','maintenance.report_templates.create','maintenance.report_templates.edit'] as $name) {
    $user->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name'=>$name,'guard_name'=>'web']));
}
$manufacturer=\App\Models\EquipmentManufacturer::create(['name'=>'Test manufacturer']);
foreach(['ahu','rtu'] as $type) {
    $category=\App\Models\EquipmentCategory::create(['name'=>strtoupper($type),'name_en'=>strtoupper($type),'status'=>true]);
    $model=\App\Models\EquipmentModel::create(['equipment_category_id'=>$category->id,'equipment_manufacturer_id'=>$manufacturer->id,'model_number'=>strtoupper($type).'-MODEL']);
    foreach(range(1,$type==='ahu'?2:1) as $number) {
        \App\Models\EquipmentUnit::create(['customer_id'=>1,'equipment_category_id'=>$category->id,'equipment_model_id'=>$model->id,
            'name'=>strtoupper($type).'-'.$number,'status'=>'operational','is_active'=>true]);
    }
    $rows=\App\Support\MaintenanceFormCatalog::defaults($type);
    $template=\App\Models\MaintenanceReportTemplate::create(['equipment_category_id'=>$category->id,'name'=>strtoupper($type).' office form',
        'name_en'=>strtoupper($type).' office form','machine_type'=>$type,'form_rows'=>$rows,'starting_materials'=>null,'status'=>true,'created_by'=>$user->id]);
    foreach(\App\Support\MaintenanceFormCatalog::initialFields($type,$rows,null) as $index=>$field)$template->fields()->create($field+['order'=>$index]);
}
echo "Equipment form fixtures ready.\n";
