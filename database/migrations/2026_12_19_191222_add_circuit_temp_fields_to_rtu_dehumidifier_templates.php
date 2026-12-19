<?php

use App\Models\MaintenanceReportTemplate;
use App\Support\MaintenanceFormCatalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // report-forms.json now gives RTU and Dehumidifier the same per-circuit suction/discharge
    // temperature rows Chiller already had. Already-seeded templates snapshotted their form_rows
    // at seed time, so they need the same re-add-missing-canonical-rows pass the template editor
    // itself runs on every save (MaintenanceFormCatalog::normalize()), scoped to only these two
    // machine types — no other equipment type is touched.
    public function up(): void
    {
        if (! MaintenanceFormCatalog::ready()) {
            return;
        }

        MaintenanceReportTemplate::whereIn('machine_type', ['rtu', 'dehumidifier'])->each(function (MaintenanceReportTemplate $template) {
            $form = MaintenanceFormCatalog::normalize($template->machine_type, $template->form_rows, $template->starting_materials);
            $template->update(['form_rows' => $form['rows'], 'starting_materials' => $form['materials']]);

            $template->fields()->delete();
            foreach (MaintenanceFormCatalog::initialFields($template->machine_type, $form['rows'], $form['materials']) as $index => $field) {
                $template->fields()->create($field + ['order' => $index]);
            }
        });
    }

    public function down(): void
    {
        // Row content, not schema — nothing to revert.
    }
};
