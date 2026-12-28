<?php

namespace App\Http\Controllers\Accounting;

use App\Exports\CustomersExport;
use App\Exports\CustomersTemplateExport;
use App\Http\Controllers\ModuleController;
use App\Imports\CustomersImport;
use App\Models\ClientExtraField;
use App\Models\ClientExtraFieldValue;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Support\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Facades\Excel;

class CustomerController extends ModuleController
{
    use FiltersClientLists;

    protected string $module = 'customers';

    public function index(Request $request)
    {
        $customers = $this->clientList($request, Customer::with(['group', 'creator']), 'customer_group_id');
        $groups = CustomerGroup::with('parent:id,name,name_en')->orderBy('name')->get(['id', 'name', 'name_en', 'parent_id']);

        return $this->moduleView('accounting.customers.index', compact('customers', 'groups'));
    }

    public function show(Customer $customer)
    {
        $customer->load(['group', 'creator', 'contacts', 'extraFieldValues.field']);

        return $this->moduleView('accounting.parties.show', ['party' => $customer]);
    }

    public function create()
    {
        $groups       = CustomerGroup::orderBy('name')->get();
        $extraFields  = ClientExtraField::forCustomers()->active()->orderBy('sort_order')->get();
        $seedContacts = [['name' => '', 'phone' => '', 'email' => '', 'job_title' => '']];

        return $this->moduleView('accounting.customers.create', compact('groups', 'extraFields', 'seedContacts'));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        unset($validated['commercial_registration_file'], $validated['personal_id_file']);

        $customer = Customer::create([
            ...$validated,
            ...$this->documentPaths($request),
            'code'       => Customer::nextCode(),
            'status'     => $request->boolean('status', true),
            'created_by' => $request->user()->id,
        ]);

        $this->syncContacts($customer, $request->input('contacts', []));
        ClientExtraFieldValue::syncFor('customer', $customer->id, $request);

        if ($request->wantsJson()) {
            return response()->json(['id' => $customer->id, 'name' => $customer->localized_name, 'code' => $customer->code]);
        }

        return redirect()->route('accounting.customers.index')
            ->with('success', __('accounting.party_added'));
    }

    public function edit(Customer $customer)
    {
        $customer->load('contacts');
        $groups       = CustomerGroup::orderBy('name')->get();
        $extraFields  = ClientExtraField::forCustomers()->active()->orderBy('sort_order')->get();
        $seedContacts = $customer->contacts->map(fn ($c) => [
            'name'      => $c->name,
            'phone'     => $c->phone ?? '',
            'email'     => $c->email ?? '',
            'job_title' => $c->job_title ?? '',
        ])->all() ?: [['name' => '', 'phone' => '', 'email' => '', 'job_title' => '']];
        $extraFieldValues = ClientExtraFieldValue::where('entity_type', 'customer')
            ->where('entity_id', $customer->id)
            ->get()
            ->keyBy('field_id');

        return $this->moduleView('accounting.customers.edit', compact('customer', 'groups', 'extraFields', 'seedContacts', 'extraFieldValues'));
    }

    public function update(Request $request, Customer $customer)
    {
        $validated = $this->validated($request);

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        unset($validated['commercial_registration_file'], $validated['personal_id_file']);

        $customer->update([
            ...$validated,
            ...$this->documentPaths($request, $customer),
            'status' => $request->boolean('status'),
        ]);

        $this->syncContacts($customer, $request->input('contacts', []));
        ClientExtraFieldValue::syncFor('customer', $customer->id, $request);

        return redirect()->route('accounting.customers.index')
            ->with('success', __('accounting.party_updated'));
    }

    public function destroy(Customer $customer)
    {
        $customer->delete();

        return redirect()->route('accounting.customers.index')
            ->with('success', __('accounting.party_deleted'));
    }

    public function importTemplate()
    {
        return Excel::download(new CustomersTemplateExport(), 'customers-import-template.xlsx');
    }

    public function export()
    {
        return Excel::download(new CustomersExport(), 'customers.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ]);

        $import = new CustomersImport($request->user()->id);
        Excel::import($import, $request->file('file'));

        if ($import->failures()->isNotEmpty()) {
            $rows = $import->failures()->map(fn ($f) => $f->row())->implode(', ');

            return back()->with('error', __('accounting.import_partial', ['rows' => $rows]));
        }

        return redirect()->route('accounting.customers.index')
            ->with('success', __('accounting.import_success'));
    }

    /** Uploads whichever of the two document photos were submitted; keeps the existing path (on edit) for whichever wasn't. */
    private function documentPaths(Request $request, ?Customer $existing = null): array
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

    private function syncContacts(Customer $customer, array $contacts): void
    {
        $customer->contacts()->delete();

        $i = 0;
        foreach ($contacts as $row) {
            $name = trim($row['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $customer->contacts()->create([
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
        return $request->validate([
            'customer_group_id'        => ['nullable', 'exists:customer_groups,id'],
            'name'                     => ['required', 'string', 'max:150'],
            'name_en'                  => ['nullable', 'string', 'max:150'],
            'phone'                    => ['nullable', 'string', 'max:30'],
            'email'                    => ['nullable', 'email', 'max:150'],
            'address'                  => ['nullable', 'string', 'max:255'],
            'tax_number'               => ['nullable', 'string', 'max:50'],
            'commercial_registration_file' => ['nullable', 'image', 'max:4096'],
            'personal_id_file'             => ['nullable', 'image', 'max:4096'],
            'opening_balance'          => ['nullable', 'numeric'],
            'shipping_address_line1'    => ['nullable', 'string', 'max:255'],
            'shipping_address_line1_en' => ['nullable', 'string', 'max:255'],
            'shipping_po_box'           => ['nullable', 'string', 'max:30'],
            'shipping_postal_code'      => ['nullable', 'string', 'max:30'],
            'shipping_city'             => ['nullable', 'string', 'max:100'],
            'shipping_city_en'          => ['nullable', 'string', 'max:100'],
            'shipping_country'          => ['nullable', 'string', 'max:100'],
            'shipping_country_en'       => ['nullable', 'string', 'max:100'],
            'status'                   => ['boolean'],
            'password'                 => ['nullable', 'string', 'min:6'],
            'contacts'                 => ['nullable', 'array'],
            'contacts.*.name'          => ['nullable', 'string', 'max:150'],
            'contacts.*.phone'         => ['nullable', 'string', 'max:30'],
            'contacts.*.email'         => ['nullable', 'email', 'max:150'],
            'contacts.*.job_title'     => ['nullable', 'string', 'max:100'],
            'extra_fields'             => ['nullable', 'array'],
            'extra_fields.*'           => ['nullable', 'string'],
            'extra_fields_images'      => ['nullable', 'array'],
            'extra_fields_images.*'    => ['nullable', 'image', 'max:4096'],
        ]);
    }
}
