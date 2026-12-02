<?php

namespace Database\Seeders;

use App\Models\EquipmentCategory;
use App\Models\MaintenanceReportTemplate;
use App\Support\MaintenanceFormCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Explicit opt-in. Never replaces existing templates or reclassifies equipment. */
class MaintenanceEquipmentFormsSeeder extends Seeder
{
    public function run(): void
    {
        if (! MaintenanceFormCatalog::ready()) throw new RuntimeException('Run the dynamic maintenance forms migration first.');
        $run = DB::table('maintenance_import_runs')->where('source', 'hvac')->whereNotNull('completed_at')->first();
        if (! $run) throw new RuntimeException('The maintenance import must be completed before resolving source category IDs.');
        $bundle = require database_path('seeders/data/maintenance-backup.php');
        $mapping = $bundle['mapping'];
        unset($bundle);
        if ($run->sha256 !== $mapping['source_sha256']) throw new RuntimeException('The maintenance source differs from the reviewed category mapping.');
        $actorId = (int) $mapping['actor_user_id'];
        $sourceActor = array_search($actorId, $mapping['users'], true);
        $actor = DB::table('users')->where('id', $actorId)->first();
        if (! $actor || $sourceActor === false || strcasecmp($actor->email, $mapping['user_emails'][$sourceActor]) !== 0) {
            throw new RuntimeException('Reviewed template import actor does not match this database.');
        }
        // Exact supplied source categories only. Heat pumps, dry coolers and other equipment are intentionally unmapped.
        $types = [1 => 'chiller', 2 => 'rtu', 3 => 'ahu', 4 => 'ccu', 5 => 'fcu', 8 => 'dehumidifier', 11 => 'split'];
        DB::transaction(function () use ($run, $types, $actorId) {
            foreach ($types as $sourceId => $type) {
                $mapping = DB::table('maintenance_import_records')->where('run_id', $run->id)->where('source_table', 'core_category')
                    ->where('source_id', $sourceId)->where('target_table', 'equipment_categories')->first();
                if (! $mapping) throw new RuntimeException('Missing reviewed category mapping '.$sourceId);
                $category = EquipmentCategory::whereKey($mapping->target_id)->lockForUpdate()->firstOrFail();
                if (MaintenanceReportTemplate::where('equipment_category_id', $category->id)->exists()) {
                    $this->command?->line('Existing category template retained: '.$category->id);
                    continue;
                }
                $rows = MaintenanceFormCatalog::defaults($type);
                $template = MaintenanceReportTemplate::create(['equipment_category_id' => $category->id,
                    'name' => 'تقرير صيانة '.$category->name, 'name_en' => MaintenanceFormCatalog::all()[$type]['label_en'].' maintenance report',
                    'machine_type' => $type, 'form_rows' => $rows, 'starting_materials' => null, 'status' => true, 'created_by' => $actorId]);
                foreach (MaintenanceFormCatalog::initialFields($type, $rows, null) as $index => $field) {
                    $template->fields()->create($field + ['order' => $index]);
                }
            }
        });
        $this->command?->info('Equipment category forms prepared; existing templates and completed reports were retained.');
    }
}
