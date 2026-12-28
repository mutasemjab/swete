<?php

namespace App\Http\Controllers\Accounting;

use App\Exports\SuppliersExport;
use App\Exports\SuppliersTemplateExport;
use App\Http\Controllers\ModuleController;
use App\Imports\SuppliersImport;
use App\Models\ClientExtraField;
use App\Models\ClientExtraFieldValue;
use App\Models\Country;
use App\Models\Governorate;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Support\FileStorage;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Mews\Purifier\Facades\Purifier;

class SupplierController extends ModuleController
{
    use FiltersClientLists;

    protected string $module = 'suppliers';

    public function index(Request $request)
    {
        $suppliers = $this->clientList($request, Supplier::with(['group', 'creator']), 'supplier_group_id');
        $groups = SupplierGroup::with('parent:id,name,name_en')->orderBy('name')->get(['id', 'name', 'name_en', 'parent_id']);

        return $this->moduleView('accounting.suppliers.index', compact('suppliers', 'groups'));
    }

    public function show(Supplier $supplier)
    {
        $supplier->load(['group', 'creator', 'contacts', 'extraFieldValues.field', 'governorate', 'country']);

        return $this->moduleView('accounting.parties.show', ['party' => $supplier]);
    }

    public function create()
    {
        $groups       = SupplierGroup::orderBy('name')->get();
        $countries    = Country::where('status', true)->orderBy('name')->get();
        $governorates = Governorate::selectable();
        $extraFields  = ClientExtraField::forSuppliers()->active()->orderBy('sort_order')->get();
        $seedContacts = [['name' => '', 'phone' => '', 'email' => '', 'job_title' => '']];

        return $this->moduleView('accounting.suppliers.create', compact('groups', 'countries', 'governorates', 'extraFields', 'seedContacts'));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        unset($validated['commercial_registration_file'], $validated['personal_id_file']);

        $supplier = Supplier::create([
            ...$validated,
            ...$this->documentPaths($request),
            'code'       => Supplier::nextCode(),
            'status'     => $request->boolean('status', true),
            'created_by' => $request->user()->id,
        ]);

        $this->syncContacts($supplier, $request->input('contacts', []));
        ClientExtraFieldValue::syncFor('supplier', $supplier->id, $request);

        if ($request->wantsJson()) {
            return response()->json(['id' => $supplier->id, 'name' => $supplier->localized_name, 'code' => $supplier->code]);
        }

        return redirect()->route('accounting.suppliers.index')
            ->with('success', __('accounting.party_added'));
    }

    public function edit(Supplier $supplier)
    {
        $supplier->load('contacts');
        $groups       = SupplierGroup::orderBy('name')->get();
        $countries    = Country::where('status', true)->orderBy('name')->get();
        $governorates = Governorate::selectable($supplier->governorate_id);
        $extraFields  = ClientExtraField::forSuppliers()->active()->orderBy('sort_order')->get();
        $seedContacts = $supplier->contacts->map(fn ($c) => [
            'name'      => $c->name,
            'phone'     => $c->phone ?? '',
            'email'     => $c->email ?? '',
            'job_title' => $c->job_title ?? '',
        ])->all() ?: [['name' => '', 'phone' => '', 'email' => '', 'job_title' => '']];
        $extraFieldValues = ClientExtraFieldValue::where('entity_type', 'supplier')
            ->where('entity_id', $supplier->id)
            ->get()
            ->keyBy('field_id');

        return $this->moduleView('accounting.suppliers.edit', compact('supplier', 'groups', 'countries', 'governorates', 'extraFields', 'seedContacts', 'extraFieldValues'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $validated = $this->validated($request);
        unset($validated['commercial_registration_file'], $validated['personal_id_file']);

        $supplier->update([
            ...$validated,
            ...$this->documentPaths($request, $supplier),
            'status' => $request->boolean('status'),
        ]);

        $this->syncContacts($supplier, $request->input('contacts', []));
        ClientExtraFieldValue::syncFor('supplier', $supplier->id, $request);

        return redirect()->route('accounting.suppliers.index')
            ->with('success', __('accounting.party_updated'));
    }

    public function destroy(Supplier $supplier)
    {
        $supplier->delete();

        return redirect()->route('accounting.suppliers.index')
            ->with('success', __('accounting.party_deleted'));
    }

    public function importTemplate()
    {
        return Excel::download(new SuppliersTemplateExport(), 'suppliers-import-template.xlsx');
    }

    public function export()
    {
        return Excel::download(new SuppliersExport(), 'suppliers.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ]);

        $import = new SuppliersImport($request->user()->id);
        Excel::import($import, $request->file('file'));

        if ($import->failures()->isNotEmpty()) {
            $rows = $import->failures()->map(fn ($f) => $f->row())->implode(', ');

            return back()->with('error', __('accounting.import_partial', ['rows' => $rows]));
        }

        return redirect()->route('accounting.suppliers.index')
            ->with('success', __('accounting.import_success'));
    }

    /** Image upload target for the shipping-instruction rich-text editor. */
    public function uploadShippingInstructionImage(Request $request)
    {
        $request->validate(['file' => ['required', 'image', 'max:4096']]);

        $path = FileStorage::store($request->file('file'), 'suppliers/shipping-instructions');

        return response()->json(['location' => FileStorage::url($path)]);
    }

    /** Uploads whichever of the two document photos were submitted; keeps the existing path (on edit) for whichever wasn't. */
    private function documentPaths(Request $request, ?Supplier $existing = null): array
    {
        $paths = [
            'commercial_registration_path' => $existing?->commercial_registration_path,
            'personal_id_path'             => $existing?->personal_id_path,
        ];

        if ($request->hasFile('commercial_registration_file')) {
            FileStorage::delete($existing?->commercial_registration_path);
            $paths['commercial_registration_path'] = FileStorage::store($request->file('commercial_registration_file'), 'clients/documents');
        }

        if ($request->hasFile('personal_id_file')) {
            FileStorage::delete($existing?->personal_id_path);
            $paths['personal_id_path'] = FileStorage::store($request->file('personal_id_file'), 'clients/documents');
        }

        return $paths;
    }

    private function syncContacts(Supplier $supplier, array $contacts): void
    {
        $supplier->contacts()->delete();

        $i = 0;
        foreach ($contacts as $row) {
            $name = trim($row['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $supplier->contacts()->create([
                'name'       => $name,
                'phone'      => $row['phone'] ?: null,
                'email'      => $row['email'] ?: null,
                'job_title'  => $row['job_title'] ?: null,
                'sort_order' => $i++,
            ]);
        }
    }


    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'supplier_group_id'       => ['nullable', 'exists:supplier_groups,id'],
            'name'                    => ['required', 'string', 'max:150'],
            'name_en'                 => ['nullable', 'string', 'max:150'],
            'phone'                   => ['nullable', 'string', 'max:30'],
            'email'                   => ['nullable', 'email', 'max:150'],
            'address'                 => ['nullable', 'string', 'max:255'],
            'tax_number'              => ['nullable', 'string', 'max:50'],
            'commercial_registration_file' => ['nullable', 'image', 'max:4096'],
            'personal_id_file'             => ['nullable', 'image', 'max:4096'],
            'opening_balance'         => ['nullable', 'numeric'],
            'location_scope'          => ['nullable', 'in:inside_jordan,outside_jordan'],
            'governorate_id'          => ['required_if:location_scope,inside_jordan', 'nullable', 'exists:governorates,id'],
            'country_id'              => ['required_if:location_scope,outside_jordan', 'nullable', 'exists:countries,id'],
            'shipping_instruction'    => ['nullable', 'string'],
            'status'                  => ['boolean'],
            'contacts'                => ['nullable', 'array'],
            'contacts.*.name'         => ['nullable', 'string', 'max:150'],
            'contacts.*.phone'        => ['nullable', 'string', 'max:30'],
            'contacts.*.email'        => ['nullable', 'email', 'max:150'],
            'contacts.*.job_title'    => ['nullable', 'string', 'max:100'],
            'extra_fields'            => ['nullable', 'array'],
            'extra_fields.*'          => ['nullable', 'string'],
            'extra_fields_images'     => ['nullable', 'array'],
            'extra_fields_images.*'   => ['nullable', 'image', 'max:4096'],
        ]);

        if (($validated['location_scope'] ?? null) === 'outside_jordan') {
            $validated['governorate_id'] = null;
        } elseif (($validated['location_scope'] ?? null) === 'inside_jordan') {
            $validated['country_id'] = null;
        }

        if (! empty($validated['shipping_instruction'])) {
            $validated['shipping_instruction'] = Purifier::clean($validated['shipping_instruction'], 'rich_text');
        }

        return $validated;
    }
}
