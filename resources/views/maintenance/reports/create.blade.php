@extends('layouts.app')

@section('title', __('maintenance.add_report'))
@section('breadcrumb', __('maintenance.add_report'))

@php($backUrl = \App\Support\BackNavigation::url())

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('maintenance.add_report') }}</h1>
        <p class="page-subtitle">{{ __('maintenance.add_report_subtitle') }}</p>
    </div>
    @include('components.back-link', ['url' => $backUrl])
</div>

@if($templates->isEmpty())
    <div class="card px-6 py-10 text-center">
        <p class="text-slate-800 font-bold text-lg mb-4">{{ __('maintenance.no_templates_available') }}</p>
        <a href="{{ route('report-templates.create') }}" class="btn-primary">
            <i class="fa-solid fa-plus"></i>
            {{ __('maintenance.add_template') }}
        </a>
    </div>
@else
<form action="{{ route('maintenance-reports.store') }}" method="POST" enctype="multipart/form-data"
      x-data="{
        templates: {{ $templates->map(fn ($t) => [
            'id'      => $t->id,
            'name'    => $t->localized_name,
            'product' => $t->material?->localized_name,
            'definition' => $t->formDefinition(),
            'fields'  => $t->fields->map(fn ($f) => [
                'id' => $f->id, 'question' => $f->localized_question, 'type' => $f->type, 'options' => $f->options ?? [],
            ])->values(),
        ])->values()->toJson() }},
        templateId: '{{ old('template_id', request('template_id')) }}',
        get selectedTemplate() { return this.templates.find(t => String(t.id) === String(this.templateId)) || null; },
        units: {{ $equipmentUnits->map(fn ($u) => ['id' => $u->id, 'name' => $u->localized_name, 'customer_id' => $u->customer_id])->values()->toJson() }},
        customerId: '{{ old('customer_id') }}',
        equipmentUnitId: '{{ old('equipment_unit_id', request('equipment_unit_id')) }}',
        get availableUnits() { return this.units.filter(u => String(u.customer_id) === String(this.customerId)); },
        formAnswers: {{ Illuminate\Support\Js::from((object) old('form_answers', [])) }}, formBuilder: null, materialBuilder: null,
        get visibleFields() {
            const selected=this.selectedTemplate;
            if(!selected?.definition)return selected?.fields || [];
            if(!this.formBuilder)return [];
            return [...this.formBuilder(selected.definition.machine_type,this.formAnswers,selected.definition),...this.materialBuilder(selected.definition.materials)].map(field=>({...field,id:field.field_key,question:document.documentElement.lang==='en'?field.question_en:field.question}));
        },
        materials: {{ collect(old('materials', []))->values()->toJson() }},
        requestedMaterials: {{ collect(old('requested_materials', []))->values()->toJson() }},
        materialStock: {{ $materialStock->toJson() }},
        addMaterial() { this.materials.push({ material_id: '', quantity: '' }); this.$nextTick(() => window.initSelect2()); },
        removeMaterial(i) { this.materials.splice(i, 1); },
        addRequestedMaterial() { this.requestedMaterials.push({ material_id: '', quantity: '' }); this.$nextTick(() => window.initSelect2()); },
        removeRequestedMaterial(i) { this.requestedMaterials.splice(i, 1); },
      }"
      x-init="$nextTick(() => window.initSelect2()); import('{{ asset('assets/maintenance/report-forms.js') }}').then(module => { formBuilder=module.buildReportFields; materialBuilder=module.startingMaterialFields; }); $watch('templateId', () => formAnswers={}); $watch('customerId', () => $nextTick(() => window.initSelect2()));">
    @csrf
    <input type="hidden" name="back" value="{{ $backUrl }}">

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-clipboard-list text-teal-500 text-sm"></i>
                {{ __('maintenance.add_report') }}
            </h3>
        </div>
        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-5">
            @include('maintenance.reports._coverage', ['coverageValue' => null, 'inheritCoverage' => true])
            <div>
                <label class="form-label">{{ __('maintenance.report_customer') }} <span class="text-rose-500">*</span></label>
                <select name="customer_id" x-model="customerId" class="js-select2 form-select @error('customer_id') is-invalid @enderror">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(old('customer_id') == $customer->id)>{{ $customer->localized_name }} ({{ $customer->code }})</option>
                    @endforeach
                </select>
                @error('customer_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('equipment.unit') }}</label>
                <select name="equipment_unit_id" x-model="equipmentUnitId" class="js-select2 form-select @error('equipment_unit_id') is-invalid @enderror">
                    <option value="">{{ __('app.none') }}</option>
                    <template x-for="unit in availableUnits" :key="unit.id">
                        <option :value="unit.id" x-text="unit.name"></option>
                    </template>
                </select>
                <p class="text-xs text-slate-400 mt-1" x-show="!customerId">{{ __('maintenance.report_select_customer_first') }}</p>
                @error('equipment_unit_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('maintenance.report_template') }} <span class="text-rose-500">*</span></label>
                <select name="template_id" x-model="templateId" class="js-select2 form-select @error('template_id') is-invalid @enderror">
                    <option value="">{{ __('maintenance.report_select_template') }}</option>
                    @foreach($templates as $template)
                        <option value="{{ $template->id }}" @selected(old('template_id', request('template_id')) == $template->id)>{{ $template->localized_name }} — {{ $template->subject_label }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-400 mt-1" x-show="!customerId">{{ __('maintenance.report_select_customer_first') }}</p>
                @error('template_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('maintenance.report_date') }} <span class="text-rose-500">*</span></label>
                <input type="date" name="date" value="{{ old('date', now()->toDateString()) }}"
                       class="form-input @error('date') is-invalid @enderror">
                @error('date')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('maintenance.report_problem') }}</label>
                <textarea name="problem" rows="2" class="form-input @error('problem') is-invalid @enderror">{{ old('problem') }}</textarea>
                @error('problem')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('maintenance.report_solution') }}</label>
                <textarea name="solution" rows="2" class="form-input @error('solution') is-invalid @enderror">{{ old('solution') }}</textarea>
                @error('solution')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div class="sm:col-span-2">
                <label class="form-label">{{ __('maintenance.report_notes') }}</label>
                <textarea name="notes" rows="2" class="form-input @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                @error('notes')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    @include('maintenance.reports._reading-units')
    <template x-if="selectedTemplate">
        <div class="card mb-5">
            <div class="card-header">
                <h3 class="font-bold text-slate-700 flex items-center gap-2">
                    <i class="fa-solid fa-list-check text-teal-500 text-sm"></i>
                    {{ __('maintenance.template_fields') }}
                </h3>
            </div>
            <div class="px-6 py-5 space-y-4">
                <template x-for="field in visibleFields" :key="field.id">
                    <div>
                        <label class="form-label" x-text="field.question"></label>

                        <template x-if="field.type === 'text'">
                            <input type="text" :name="`${selectedTemplate.definition?'form_answers':'answers'}[${field.id}]`" :value="selectedTemplate.definition ? (formAnswers[field.id] ?? field.answer ?? '') : ''" @input="if(selectedTemplate.definition)formAnswers[field.id]=$event.target.value" class="form-input">
                        </template>
                        <template x-if="field.type === 'number'">
                            <input type="number" step="0.001" :name="`${selectedTemplate.definition?'form_answers':'answers'}[${field.id}]`" :value="selectedTemplate.definition ? (formAnswers[field.id] ?? field.answer ?? '') : ''" @input="if(selectedTemplate.definition)formAnswers[field.id]=$event.target.value" dir="ltr" class="form-input">
                        </template>
                        <template x-if="field.type === 'boolean'">
                            <select :name="`answers[${field.id}]`" class="form-select">
                                <option value="">{{ __('app.select') }}</option>
                                <option value="1">{{ __('app.yes') }}</option>
                                <option value="0">{{ __('app.no') }}</option>
                            </select>
                        </template>
                        <template x-if="field.type === 'choice'">
                            <select :name="`${selectedTemplate.definition?'form_answers':'answers'}[${field.id}]`" @change="if(selectedTemplate.definition)formAnswers[field.id]=$event.target.value" class="form-select">
                                <option value="" :disabled="selectedTemplate.definition && field.section==='config'" :hidden="selectedTemplate.definition && field.section==='config'">{{ __('app.select') }}</option>
                                <template x-for="opt in field.options" :key="opt">
                                    <option :value="opt" x-text="opt" :selected="selectedTemplate.definition && opt===(formAnswers[field.id] ?? field.answer)"></option>
                                </template>
                            </select>
                        </template>
                        <template x-if="field.type === 'images'">
                            <div>
                                <input type="file" :name="`answers[${field.id}][]`" multiple accept="image/*" class="form-input">
                                <p class="text-xs text-slate-400 mt-1">{{ __('maintenance.report_images_hint') }}</p>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </template>

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-boxes-stacked text-teal-500 text-sm"></i>
                {{ __('maintenance.report_materials_used') }}
            </h3>
            <button type="button" @click="addMaterial()" class="btn-secondary btn-sm">
                <i class="fa-solid fa-plus"></i>
                {{ __('maintenance.report_add_material') }}
            </button>
        </div>
        <div class="px-6 py-5">
            <p class="text-xs text-slate-400 mb-4">{{ __('maintenance.report_materials_used_hint') }}</p>
            <template x-if="materials.length === 0">
                <p class="text-sm text-slate-400">{{ __('maintenance.report_no_materials') }}</p>
            </template>
            <div class="space-y-3">
                <template x-for="(row, index) in materials" :key="index">
                    <div class="flex items-start gap-3">
                        <div class="flex-1">
                            <select :name="`materials[${index}][material_id]`" x-model="row.material_id" class="js-select2 form-select" required>
                                <option value="">{{ __('maintenance.report_material') }}</option>
                                @foreach($materials as $material)
                                    <option value="{{ $material->id }}">{{ $material->localized_name }} ({{ $material->code }})</option>
                                @endforeach
                            </select>
                            <template x-if="row.material_id">
                                <p class="mt-1 text-[11px] text-slate-500">
                                    <i class="fa-solid fa-warehouse text-slate-400"></i>
                                    {{ __('maintenance.report_current_stock') }}:
                                    <span class="font-bold text-slate-700" x-text="materialStock[row.material_id] || 0"></span>
                                </p>
                            </template>
                        </div>
                        <div class="w-32">
                            <input type="number" :name="`materials[${index}][quantity]`" x-model="row.quantity"
                                   step="0.001" min="0.001" dir="ltr" class="form-input" placeholder="{{ __('maintenance.report_quantity') }}" required>
                        </div>
                        <button type="button" @click="removeMaterial(index)" class="p-2.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                            <i class="fa-solid fa-trash text-sm"></i>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-truck-ramp-box text-indigo-500 text-sm"></i>
                {{ __('maintenance.report_materials_requested') }}
            </h3>
            <button type="button" @click="addRequestedMaterial()" class="btn-secondary btn-sm">
                <i class="fa-solid fa-plus"></i>
                {{ __('maintenance.report_add_requested_material') }}
            </button>
        </div>
        <div class="px-6 py-5">
            <p class="text-xs text-slate-400 mb-4">{{ __('maintenance.report_materials_requested_hint') }}</p>
            <template x-if="requestedMaterials.length === 0">
                <p class="text-sm text-slate-400">{{ __('maintenance.report_no_requested_materials') }}</p>
            </template>
            <div class="space-y-3">
                <template x-for="(row, index) in requestedMaterials" :key="index">
                    <div class="flex items-start gap-3">
                        <div class="flex-1">
                            <select :name="`requested_materials[${index}][material_id]`" x-model="row.material_id" class="js-select2 form-select" required>
                                <option value="">{{ __('maintenance.report_material') }}</option>
                                @foreach($materials as $material)
                                    <option value="{{ $material->id }}">{{ $material->localized_name }} ({{ $material->code }})</option>
                                @endforeach
                            </select>
                            <template x-if="row.material_id">
                                <p class="mt-1 text-[11px] text-slate-500">
                                    <i class="fa-solid fa-warehouse text-slate-400"></i>
                                    {{ __('maintenance.report_current_stock') }}:
                                    <span class="font-bold text-slate-700" x-text="materialStock[row.material_id] || 0"></span>
                                </p>
                            </template>
                        </div>
                        <div class="w-32">
                            <input type="number" :name="`requested_materials[${index}][quantity]`" x-model="row.quantity"
                                   step="0.001" min="0.001" dir="ltr" class="form-input" placeholder="{{ __('maintenance.report_quantity') }}" required>
                        </div>
                        <button type="button" @click="removeRequestedMaterial(index)" class="p-2.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                            <i class="fa-solid fa-trash text-sm"></i>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-signature text-teal-500 text-sm"></i>
                {{ __('app.signatures') }}
            </h3>
        </div>
        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-5">
            @include('maintenance.reports._signature-pad', ['field' => 'creator_signature', 'label' => __('maintenance.signature_creator'), 'required' => true])
            @include('maintenance.reports._signature-pad', ['field' => 'customer_signature', 'label' => __('maintenance.signature_customer'), 'required' => false])
        </div>
    </div>

    <div class="flex items-center gap-3">
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i>
            {{ __('maintenance.add_report') }}
        </button>
        <a href="{{ $backUrl }}" class="btn-secondary">{{ __('app.cancel') }}</a>
    </div>
</form>
@endif
@endsection
