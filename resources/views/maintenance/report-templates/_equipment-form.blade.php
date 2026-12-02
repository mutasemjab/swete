@php
    $savedDefinition = old('definition') ? json_decode(old('definition'), true) : null;
    $editor = ['catalog' => $formCatalog, 'machine_type' => old('machine_type', $template?->machine_type),
        'rows' => $savedDefinition['rows'] ?? $template?->form_rows ?? [],
        'materials' => $savedDefinition['materials'] ?? $template?->starting_materials ?? [],
        'name' => old('name', $template?->name), 'name_en' => old('name_en', $template?->name_en)];
@endphp
<script src="{{ asset('assets/maintenance/template-editor.js') }}"></script>
<div x-data="maintenanceTemplateEditor({{ Illuminate\Support\Js::from($editor) }})">
    <input type="hidden" name="form_mode" value="equipment">
    <input type="hidden" name="definition" :value="definition()">
    @if($errors->any())
    <div class="card p-4 mb-5 text-rose-700" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
    @endif
    <div class="card p-5 mb-5">
        <p class="text-sm text-slate-600 mb-4">{{ __('maintenance.equipment_form_inheritance') }}</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="form-label">{{ __('equipment.category') }}</label>
                <select name="equipment_category_id" class="form-select" required>
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('equipment_category_id', $template?->equipment_category_id) == $category->id)>{{ $category->localized_name }}</option>@endforeach
                </select>
            </div>
            <div><label class="form-label">{{ __('maintenance.equipment_form_type') }}</label>
                <select name="machine_type" x-model="machineType" @change="changeType()" class="form-select" required>
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($formCatalog as $key => $form)<option value="{{ $key }}">{{ app()->isLocale('ar') ? $form['label_ar'] : $form['label_en'] }}</option>@endforeach
                </select>
            </div>
            <div><label class="form-label">{{ __('maintenance.template_name') }}</label><input name="name" x-model="name" class="form-input" maxlength="150" required></div>
            <div><label class="form-label">{{ __('app.name_en') }}</label><input name="name_en" x-model="nameEn" class="form-input" maxlength="150" dir="ltr"></div>
            <div><input type="hidden" name="status" value="0"><label class="inline-flex gap-2"><input type="checkbox" name="status" value="1" @checked(old('status', $template?->status ?? true))> {{ __('app.active') }}</label></div>
        </div>
    </div>
    <div class="card p-5 mb-5" x-show="machineType">
        <div class="flex items-center justify-between mb-3"><h3 class="font-bold">{{ __('maintenance.template_fields') }}</h3>
            <button type="button" class="btn-secondary btn-sm" @click="addCustom()">{{ __('maintenance.equipment_form_add_text') }}</button></div>
        <p class="text-sm text-slate-500 mb-4">{{ __('maintenance.equipment_form_rows_hint') }}</p>
        <div class="space-y-3">
            <template x-for="(row,index) in rows" :key="row.key">
                <div class="border border-slate-200 rounded-xl p-3" :class="row.hidden ? 'opacity-60' : ''">
                    <div class="flex gap-2 items-center mb-2"><span x-text="index+1" class="font-bold"></span><code dir="ltr" x-text="row.key" class="text-xs"></code><span x-text="phase(row)" class="text-xs"></span>
                        <span x-show="row.custom" class="text-xs">{{ __('maintenance.equipment_form_custom_text') }}</span>
                        <div class="ms-auto flex gap-2"><button type="button" @click="move(index,-1)" :disabled="index===0" aria-label="Move up">↑</button><button type="button" @click="move(index,1)" :disabled="index===rows.length-1" aria-label="Move down">↓</button></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div><label class="form-label">{{ __('maintenance.template_field_question') }}</label><input x-model="row.label_ar" class="form-input" maxlength="240" required></div>
                        <div><label class="form-label">{{ __('app.name_en') }}</label><input x-model="row.label_en" class="form-input" dir="ltr" maxlength="240" required></div>
                    </div>
                    <div class="flex gap-3 mt-2"><label class="inline-flex gap-2 text-sm"><input type="checkbox" x-model="row.hidden" :disabled="protectedRow(row)"> {{ __('maintenance.equipment_form_hidden') }}</label>
                        <button x-show="row.custom" type="button" @click="rows.splice(index,1)" class="text-rose-600 text-sm">{{ __('app.delete') }}</button></div>
                </div>
            </template>
        </div>
    </div>
    <div class="card p-5 mb-5">
        <h3 class="font-bold mb-3">{{ __('maintenance.equipment_form_materials') }}</h3>
        <p class="text-sm text-slate-500 mb-3">{{ __('maintenance.equipment_form_materials_hint') }}</p>
        <template x-for="(material,index) in materials" :key="index"><div class="flex gap-2 mb-2">
            <input x-model="material.description" class="form-input" placeholder="{{ __('maintenance.equipment_form_material_description') }}" required>
            <input x-model="material.unit" class="form-input" placeholder="{{ __('maintenance.equipment_form_material_unit') }}" required>
            <button type="button" @click="materials.splice(index,1)" class="btn-secondary">{{ __('app.delete') }}</button>
        </div></template>
        <button type="button" @click="materials.push({description:'',unit:''})" class="btn-secondary btn-sm">{{ __('maintenance.equipment_form_add_material') }}</button>
    </div>
    <details class="card p-5 mb-5"><summary class="cursor-pointer font-bold">{{ __('maintenance.equipment_form_json') }}</summary>
        <textarea x-model="pasted" rows="8" class="form-input mt-4" dir="ltr" placeholder='{"ahu":{"rows":[],"materials":null}}'></textarea>
        <p x-text="error" class="text-rose-600" role="alert"></p>
        <div class="flex gap-2 mt-3"><button type="button" @click="importJson()" class="btn-secondary">{{ __('maintenance.equipment_form_import') }}</button><button type="button" @click="exportJson()" class="btn-secondary">{{ __('maintenance.equipment_form_export') }}</button></div>
    </details>
</div>
