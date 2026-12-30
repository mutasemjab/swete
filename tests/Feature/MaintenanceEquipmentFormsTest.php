<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\EquipmentCategory;
use App\Models\EquipmentUnit;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceReportTemplate;
use App\Models\User;
use App\Support\MaintenanceFormCatalog;
use App\Support\ReportTemplateResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MaintenanceEquipmentFormsTest extends TestCase
{
    private EquipmentCategory $category;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,'filesystems.default'=>'local','activitylog.enabled'=>false]);
        DB::purge('sqlite');
        app('url')->forceRootUrl('http://localhost');
        $this->artisan('migrate',['--database'=>'sqlite','--force'=>true])->assertExitCode(0);
        Storage::fake('local');Storage::fake('maintenance_private');
        $user=User::factory()->create(['status'=>true]);
        foreach(['maintenance.view','maintenance.report_templates.create','maintenance.report_templates.edit','maintenance.reports.create','maintenance.reports.edit'] as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name'=>$permission,'guard_name'=>'web']));
        }
        $this->actingAs($user);
        $this->category=EquipmentCategory::create(['name'=>'AHU category']);
        $this->customer=Customer::create(['name'=>'Form client','code'=>'FORM-CLIENT']);
    }

    private function payload(string $type='ahu', ?array $rows=null): array
    {
        return ['form_mode'=>'equipment','equipment_category_id'=>$this->category->id,'machine_type'=>$type,
            'name'=>'Equipment checklist','name_en'=>'Equipment checklist','status'=>true,
            'definition'=>json_encode(['rows'=>$rows ?? MaintenanceFormCatalog::defaults($type),'materials'=>null])];
    }

    public function test_office_reading_units_and_vrf_suction_temperature_are_saved_and_calculated(): void
    {
        $this->post(route('report-templates.store'), $this->payload('vrf'))->assertRedirect();
        $this->post(route('maintenance-reports.store'), [
            'template_id' => MaintenanceReportTemplate::first()->id, 'customer_id' => $this->customer->id, 'date' => '2026-12-23',
            'form_answers' => ['refrigerant' => 'R134a', 'low_pressure' => '2.92803', 'suction_temp' => '50'],
            'reading_units' => ['temp_unit' => 'F', 'pressure_unit' => 'bar', 'pressure_reference' => 'absolute', 'atmosphere_bar' => '1.01325'],
            'creator_signature' => UploadedFile::fake()->image('signature.png'),
        ])->assertSessionHasNoErrors();
        $report = MaintenanceReport::firstOrFail();
        $this->assertSame('F', $report->fields()->where('field_key', 'temp_unit')->value('answer'));
        $this->get(route('maintenance-reports.show', $report))->assertOk()->assertSee('10 K');
    }

    public function test_invalid_office_update_rolls_back_header_and_all_readings(): void
    {
        $this->post(route('report-templates.store'), $this->payload('vrf'));
        $this->post(route('maintenance-reports.store'), ['template_id' => MaintenanceReportTemplate::first()->id,
            'customer_id' => $this->customer->id, 'date' => '2026-12-23', 'solution' => 'Original',
            'form_answers' => ['low_pressure' => '4', 'suction_temp' => '12'],
            'creator_signature' => UploadedFile::fake()->image('signature.png')])->assertSessionHasNoErrors();
        $report = MaintenanceReport::firstOrFail();
        $before = $report->fields->pluck('answer', 'id')->all();
        $answers = $before;
        $answers[$report->fields->firstWhere('field_key', 'suction_temp')->id] = 'invalid';
        $this->put(route('maintenance-reports.update', $report), ['customer_id' => $this->customer->id,
            'date' => '2026-12-23', 'solution' => 'Should roll back', 'answers' => $answers])->assertSessionHasErrors();
        $this->assertSame('Original', $report->fresh()->solution);
        $this->assertSame($before, $report->fresh()->fields->pluck('answer', 'id')->all());
    }

    public function test_office_rejects_equipment_of_a_different_customer(): void
    {
        $this->post(route('report-templates.store'), $this->payload('vrf'));
        $other = Customer::create(['name' => 'Other customer', 'code' => 'OTHER-CUSTOMER']);
        $maker = \App\Models\EquipmentManufacturer::create(['name' => 'Test']);
        $model = \App\Models\EquipmentModel::create(['equipment_manufacturer_id' => $maker->id, 'equipment_category_id' => $this->category->id, 'model_number' => 'TEST']);
        $unit = EquipmentUnit::create(['customer_id' => $other->id, 'equipment_category_id' => $this->category->id, 'equipment_model_id' => $model->id, 'name' => 'Other unit', 'status' => 'operational']);
        $this->post(route('maintenance-reports.store'), ['template_id' => MaintenanceReportTemplate::first()->id,
            'customer_id' => $this->customer->id, 'equipment_unit_id' => $unit->id, 'date' => '2026-12-23',
            'creator_signature' => UploadedFile::fake()->image('signature.png')])->assertSessionHasErrors('customer_id');
        $this->assertSame(0, MaintenanceReport::count());
    }

    public function test_editor_creates_category_form_and_offline_data_inherits_it_for_every_unit(): void
    {
        $this->get(route('report-templates.create'))->assertOk()->assertSee('template-editor.js')->assertDontSee('name="material_id"',false);
        $this->post(route('report-templates.store'),$this->payload())->assertRedirect();
        $template=MaintenanceReportTemplate::firstOrFail();
        $this->assertNull($template->material_id);
        $this->assertSame('ahu',$template->machine_type);
        $this->assertNull($template->starting_materials);
        $manufacturer=DB::table('equipment_manufacturers')->insertGetId(['name'=>'Test manufacturer']);
        $model=DB::table('equipment_models')->insertGetId(['equipment_manufacturer_id'=>$manufacturer,'equipment_category_id'=>$this->category->id,'model_number'=>'AHU-TEST']);
        foreach(['AHU-001','AHU-002'] as $name) {
            $unit=EquipmentUnit::create(['name'=>$name,'customer_id'=>$this->customer->id,'equipment_category_id'=>$this->category->id,'equipment_model_id'=>$model,'status'=>'operational','is_active'=>true]);
            $this->assertSame($template->id,ReportTemplateResolver::forUnit($unit)->id);
        }
        $this->getJson(route('maintenance-visits.mobile.data'))->assertOk()->assertJsonPath('templates.0.equipment_category_id',$this->category->id)
            ->assertJsonPath('templates.0.definition.machine_type','ahu')->assertJsonCount(2,'units');
        $this->assertFalse($template->fields->contains(fn($field)=>str_starts_with($field->field_key,'compressor_')));
    }

    public function test_protected_counts_and_cross_type_standard_keys_are_rejected_without_partial_templates(): void
    {
        $rows=MaintenanceFormCatalog::defaults('ahu');
        $rows[0]['hidden']=true;
        $this->postJson(route('report-templates.store'),$this->payload('ahu',$rows))->assertUnprocessable();
        $rows=MaintenanceFormCatalog::defaults('ahu');
        $rows[]=['key'=>'compressor_#_amps','label_en'=>'Compressor #','label_ar'=>'الضاغط #','hidden'=>false,'custom'=>false];
        $this->postJson(route('report-templates.store'),$this->payload('ahu',$rows))->assertUnprocessable();
        $this->assertSame(0,MaintenanceReportTemplate::count());
    }

    public function test_custom_text_rows_and_missing_standard_defaults_are_preserved(): void
    {
        $row=['key'=>'custom_belt0001','label_en'=>'Belt condition','label_ar'=>'حالة السير','hidden'=>false,'custom'=>true];
        $this->post(route('report-templates.store'),$this->payload('ahu',[$row]))->assertRedirect();
        $template=MaintenanceReportTemplate::firstOrFail();
        $this->assertCount(count(MaintenanceFormCatalog::defaults('ahu'))+1,$template->form_rows);
        $custom=$template->fields->firstWhere('field_key','custom_belt0001');
        $this->assertSame('text',$custom->type);
        $this->assertNull($custom->options);
    }

    public function test_invalid_custom_keys_and_missing_repeat_markers_are_rejected(): void
    {
        $row=['key'=>'custom_belt','label_en'=>'Belt condition','label_ar'=>'حالة السير','hidden'=>false,'custom'=>true];
        $this->postJson(route('report-templates.store'),$this->payload('ahu',[$row]))->assertUnprocessable();
        $rows=MaintenanceFormCatalog::defaults('rtu');
        foreach($rows as &$field)if(str_contains($field['key'],'#')){$field['label_en']='No number';break;}
        $this->postJson(route('report-templates.store'),$this->payload('rtu',$rows))->assertUnprocessable();
    }

    public function test_category_cannot_have_two_active_equipment_forms(): void
    {
        $this->post(route('report-templates.store'),$this->payload())->assertRedirect();
        $this->postJson(route('report-templates.store'),$this->payload())->assertUnprocessable()->assertJsonValidationErrors('equipment_category_id');
        $this->assertSame(1,MaintenanceReportTemplate::count());
    }

    public function test_saved_report_keeps_expanded_fields_after_template_changes(): void
    {
        $this->post(route('report-templates.store'),$this->payload('rtu'))->assertRedirect();
        $template=MaintenanceReportTemplate::firstOrFail();
        $this->post(route('maintenance-reports.store'),['template_id'=>$template->id,'customer_id'=>$this->customer->id,
            'date'=>'2026-12-02','form_answers'=>['unit_phase'=>'Three Phase (3Ph)','compressor_count'=>'5','circuit_count'=>'3',
                'supply_fan_count'=>'2','extract_fan_count'=>'3','return_fan_count'=>'0','compressor_5_amps_l3'=>'9.3'],
            'creator_signature'=>UploadedFile::fake()->image('signature.png')])->assertRedirect();
        $report=MaintenanceReport::firstOrFail();
        $this->assertSame('9.3',$report->fields()->where('field_key','compressor_5_amps_l3')->value('answer'));
        $this->assertTrue($report->fields()->where('field_key','extract_fan_3_amps_l3')->exists());
        $this->assertFalse($report->fields()->where('field_key','return_fan_1_amps_l1')->exists());
        $before=$report->fields()->orderBy('id')->get()->toJson();
        $rows=$template->form_rows;$rows[0]['label_en']='Changed label';
        $this->put(route('report-templates.update',$template),$this->payload('rtu',$rows))->assertRedirect();
        $this->assertSame($before,$report->fields()->orderBy('id')->get()->toJson());
        $this->assertNotSame('Changed label',$report->form_definition['rows'][0]['label_en']);
    }

    public function test_invalid_phase_or_count_does_not_leave_a_partial_report(): void
    {
        $this->post(route('report-templates.store'),$this->payload('rtu'))->assertRedirect();
        $this->postJson(route('maintenance-reports.store'),['template_id'=>MaintenanceReportTemplate::first()->id,
            'customer_id'=>$this->customer->id,'date'=>'2026-12-02','form_answers'=>['compressor_count'=>'9']])->assertUnprocessable();
        $this->postJson(route('maintenance-reports.store'),['template_id'=>MaintenanceReportTemplate::first()->id,
            'customer_id'=>$this->customer->id,'date'=>'2026-12-02','form_answers'=>['unit_phase'=>'']])->assertUnprocessable();
        $this->assertSame(0,MaintenanceReport::count());
    }

    public function test_report_created_by_a_regular_user_awaits_review_but_a_maintenance_manager_is_approved_directly(): void
    {
        $this->post(route('report-templates.store'), $this->payload('ahu'))->assertRedirect();
        $template = MaintenanceReportTemplate::firstOrFail();

        $this->post(route('maintenance-reports.store'), [
            'template_id' => $template->id, 'customer_id' => $this->customer->id, 'date' => '2026-12-30',
            'creator_signature' => UploadedFile::fake()->image('signature.png'),
        ])->assertSessionHasNoErrors();
        $report = MaintenanceReport::sole();
        $this->assertSame('received', $report->content_status);

        $manager = User::factory()->create(['status' => true, 'is_maintenance_manager' => true]);
        $manager->givePermissionTo(Permission::firstOrCreate(['name' => 'maintenance.reports.create', 'guard_name' => 'web']));
        $manager->givePermissionTo(Permission::firstOrCreate(['name' => 'maintenance.view', 'guard_name' => 'web']));
        $this->actingAs($manager);

        $this->post(route('maintenance-reports.store'), [
            'template_id' => $template->id, 'customer_id' => $this->customer->id, 'date' => '2026-12-30',
            'creator_signature' => UploadedFile::fake()->image('signature.png'),
        ])->assertSessionHasNoErrors();
        $managerReport = MaintenanceReport::where('created_by', $manager->id)->sole();
        $this->assertSame('approved', $managerReport->content_status);
        $this->assertSame($manager->id, $managerReport->approved_by);
        $this->assertNotNull($managerReport->approved_at);
    }
}
