<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\ModuleController;
use App\Models\EquipmentCategory;
use App\Models\Material;
use App\Models\MaintenanceReportTemplate;
use App\Support\MaintenanceFormCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Manages the LIVE, editable question definitions used to fill out NEW reports.
 * Deliberately never touches an already-filled MaintenanceReport — those keep their own permanent
 * copy of every field (see MaintenanceReportField) regardless of what happens here afterward.
 */
class ReportTemplateController extends ModuleController
{
    protected string $module = 'maintenance';

    public function index()
    {
        $templates = MaintenanceReportTemplate::with(['material', 'category'])->withCount('reports')->orderBy('name')->get();

        return $this->moduleView('maintenance.report-templates.index', compact('templates'));
    }

    public function create()
    {
        return $this->moduleView('maintenance.report-templates.create', [
            'template' => null,
        ] + $this->pickers());
    }

    public function store(Request $request)
    {
        $this->saveTemplate($request, new MaintenanceReportTemplate(['created_by' => $request->user()->id]));

        return redirect()->route('report-templates.index')
            ->with('success', __('maintenance.template_added'));
    }

    public function edit(MaintenanceReportTemplate $reportTemplate)
    {
        $reportTemplate->load('fields');

        return $this->moduleView('maintenance.report-templates.edit', [
            'template' => $reportTemplate,
        ] + $this->pickers());
    }

    public function update(Request $request, MaintenanceReportTemplate $reportTemplate)
    {
        $this->saveTemplate($request, $reportTemplate);

        return redirect()->route('report-templates.index')
            ->with('success', __('maintenance.template_updated'));
    }

    private function pickers(): array
    {
        return [
            'materials'  => Material::confirmed()->where('status', true)->orderBy('name')->get(),
            'categories' => EquipmentCategory::where('status', true)->orderBy('name')->get(),
            'formCatalog' => MaintenanceFormCatalog::all(),
            'dynamicFormsReady' => MaintenanceFormCatalog::ready(),
        ];
    }

    private function saveTemplate(Request $request, MaintenanceReportTemplate $template): void
    {
        $dynamic = $request->input('form_mode') === 'equipment';
        if ($dynamic) {
            abort_unless(MaintenanceFormCatalog::ready(), 409);
            try {
                $definition = json_decode($request->input('definition', ''), true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($definition)) throw new \JsonException('Expected a form object.');
            } catch (\JsonException $error) {
                throw ValidationException::withMessages(['definition' => 'تعريف القالب غير صالح.']);
            }
            $request->merge(['rows' => $definition['rows'] ?? null, 'materials' => $definition['materials'] ?? null]);
            $validated = $request->validate([
                'equipment_category_id' => ['required', 'integer', 'exists:equipment_categories,id'],
                'machine_type' => ['required', Rule::in(array_keys(MaintenanceFormCatalog::all()))],
                'name' => ['required', 'string', 'max:150'], 'name_en' => ['nullable', 'string', 'max:150'], 'status' => ['boolean'],
                'rows' => ['required', 'array', 'max:150'], 'rows.*.key' => ['required', 'string', 'max:150'],
                'rows.*.label_en' => ['required', 'string', 'max:240'], 'rows.*.label_ar' => ['required', 'string', 'max:240'],
                'rows.*.hidden' => ['required', 'boolean'], 'rows.*.custom' => ['required', 'boolean'],
                'materials' => ['nullable', 'array', 'max:40'], 'materials.*.description' => ['required', 'string', 'max:255'],
                'materials.*.unit' => ['required', 'string', 'max:40'],
            ]);
            $form = MaintenanceFormCatalog::normalize($validated['machine_type'], $validated['rows'], $validated['materials'] ?? null);
            $attributes = ['material_id' => null, 'equipment_category_id' => $validated['equipment_category_id'],
                'machine_type' => $validated['machine_type'], 'form_rows' => $form['rows'], 'starting_materials' => $form['materials']];
            $fields = MaintenanceFormCatalog::initialFields($validated['machine_type'], $form['rows'], $form['materials']);
        } else {
            abort_if((bool) $template->machine_type, 422);
            $validated = $this->validated($request);
            if (! $template->exists && $validated['subject_type'] !== 'category') {
                throw ValidationException::withMessages(['subject_type' => 'اربط القوالب الجديدة بتصنيف الجهاز.']);
            }
            $attributes = ['material_id' => $validated['subject_type'] === 'material' ? $validated['material_id'] : null,
                'equipment_category_id' => $validated['subject_type'] === 'category' ? $validated['equipment_category_id'] : null];
            $fields = $validated['fields'];
        }
        $attributes += ['name' => $validated['name'], 'name_en' => $validated['name_en'] ?? null,
            'status' => $request->boolean('status', ! $template->exists)];
        DB::transaction(function () use ($template, $attributes, $fields, $dynamic) {
            if ($dynamic) {
                EquipmentCategory::whereKey($attributes['equipment_category_id'])->lockForUpdate()->firstOrFail();
                if ($attributes['status'] && MaintenanceReportTemplate::where('equipment_category_id', $attributes['equipment_category_id'])
                    ->where('status', true)->whereNotNull('machine_type')->where('id', '!=', $template->id ?? 0)->exists()) {
                    throw ValidationException::withMessages(['equipment_category_id' => 'يوجد قالب جهاز فعال لهذا التصنيف؛ عدّله أو عطّله أولًا.']);
                }
            }
            $template->fill($attributes)->save();
            $this->syncFields($template, $fields);
        });
    }

    /** Deletion is always safe: every filled report already carries its own permanent copy of its fields. */
    public function destroy(MaintenanceReportTemplate $reportTemplate)
    {
        $reportTemplate->delete();

        return redirect()->route('report-templates.index')
            ->with('success', __('maintenance.template_deleted'));
    }

    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'subject_type'         => ['required', 'in:material,category'],
            'material_id'          => ['required_if:subject_type,material', 'nullable', 'exists:materials,id'],
            'equipment_category_id' => ['required_if:subject_type,category', 'nullable', 'exists:equipment_categories,id'],
            'name'                 => ['required', 'string', 'max:150'],
            'name_en'              => ['nullable', 'string', 'max:150'],
            'status'               => ['boolean'],
            'fields'               => ['required', 'array', 'min:1'],
            'fields.*.question'    => ['required', 'string', 'max:255'],
            'fields.*.question_en' => ['nullable', 'string', 'max:255'],
            'fields.*.type'        => ['required', 'string', 'in:' . implode(',', \App\Models\MaintenanceReportTemplateField::TYPES)],
            'fields.*.options'     => ['nullable', 'array'],
            'fields.*.options.*'   => ['nullable', 'string', 'max:150'],
        ]);

        foreach ($validated['fields'] as $index => $field) {
            if ($field['type'] === 'choice') {
                $options = array_values(array_filter(array_map('trim', $field['options'] ?? [])));

                if (count($options) < 2) {
                    throw ValidationException::withMessages([
                        "fields.$index.options" => __('maintenance.template_choice_options_min'),
                    ]);
                }

                $validated['fields'][$index]['options'] = $options;
            } else {
                $validated['fields'][$index]['options'] = null;
            }
        }

        return $validated;
    }

    private function syncFields(MaintenanceReportTemplate $template, array $fields): void
    {
        $template->fields()->delete();

        foreach ($fields as $index => $field) {
            $template->fields()->create(array_intersect_key($field, array_flip(['field_key', 'section', 'default_answer'])) + [
                'question'    => $field['question'],
                'question_en' => $field['question_en'] ?? null,
                'type'        => $field['type'],
                'options'     => $field['options'],
                'order'       => $index,
            ]);
        }
    }
}
