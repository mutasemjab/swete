<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\ModuleController;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturnInvoice;
use App\Models\StockVoucher;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Support\BackNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseReturnInvoiceController extends ModuleController
{
    protected string $module = 'warehouse';

    public function index(Request $request)
    {
        $invoices = PurchaseReturnInvoice::with(['supplier', 'warehouse'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return $this->moduleView('warehouse.purchase-return-invoices.index', compact('invoices'));
    }

    public function create(Request $request)
    {
        // Reached from a Purchase Invoice's own "Create return" button (?purchase_invoice_id=X)
        // — supplier/warehouse/items are prefilled from it, never re-typed.
        $purchaseInvoice = null;
        if ($request->filled('purchase_invoice_id')) {
            $purchaseInvoice = PurchaseInvoice::with('items')->findOrFail($request->input('purchase_invoice_id'));
        }

        return $this->moduleView('warehouse.purchase-return-invoices.create', [
            'purchaseInvoice' => $purchaseInvoice,
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier_id'          => ['required', 'exists:suppliers,id'],
            'warehouse_id'         => ['required', 'exists:warehouses,id'],
            'purchase_invoice_id'  => ['nullable', 'exists:purchase_invoices,id'],
            'date'                 => ['required', 'date'],
            'notes'                => ['nullable', 'string'],
            'items'                => ['required', 'array', 'min:1'],
            'items.*.material_id'  => ['required', 'exists:materials,id'],
            'items.*.quantity'     => ['required', 'numeric', 'min:0.001'],
            'items.*.unit_price'   => ['required', 'numeric', 'min:0'],
            'items.*.notes'        => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $invoice = DB::transaction(function () use ($validated, $request) {
                $subtotal = collect($validated['items'])->sum(fn ($i) => $i['quantity'] * $i['unit_price']);

                $invoice = PurchaseReturnInvoice::create([
                    'number'               => PurchaseReturnInvoice::nextNumber(),
                    'supplier_id'          => $validated['supplier_id'],
                    'warehouse_id'         => $validated['warehouse_id'],
                    'purchase_invoice_id'  => $validated['purchase_invoice_id'] ?? null,
                    'date'                 => $validated['date'],
                    'notes'                => $validated['notes'] ?? null,
                    'subtotal'             => $subtotal,
                    'total'                => $subtotal,
                    'created_by'           => $request->user()->id,
                ]);

                foreach ($validated['items'] as $item) {
                    $invoice->items()->create([
                        'material_id' => $item['material_id'],
                        'quantity'    => $item['quantity'],
                        'unit_price'  => $item['unit_price'],
                        'total'       => $item['quantity'] * $item['unit_price'],
                        'notes'       => $item['notes'] ?? null,
                    ]);
                }

                // Goods go back OUT to the supplier — an 'issue' voucher, the mirror image of the
                // 'receipt' voucher PurchaseInvoiceController::store() creates. post() itself checks
                // there's enough stock to give back, throwing warehouse.insufficient_stock if not.
                $voucher = StockVoucher::create([
                    'type'         => 'issue',
                    'number'       => StockVoucher::nextNumber('issue'),
                    'warehouse_id' => $invoice->warehouse_id,
                    'reference_no' => $invoice->number,
                    'notes'        => __('warehouse.purchase_return_invoice_voucher_notes', ['number' => $invoice->number]),
                    'date'         => $invoice->date,
                    'status'       => 'draft',
                    'created_by'   => $request->user()->id,
                ]);

                foreach ($invoice->items as $item) {
                    $voucher->items()->create([
                        'material_id' => $item->material_id,
                        'quantity'    => $item->quantity,
                    ]);
                }

                $voucher->post($request->user());
                $invoice->update(['stock_voucher_id' => $voucher->id]);

                return $invoice;
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['items' => __($e->getMessage())]);
        }

        return redirect()->route('purchase-return-invoices.show', [$invoice, 'back' => $request->input('back')])
            ->with('success', __('warehouse.purchase_return_invoice_added'));
    }

    public function show(Request $request, PurchaseReturnInvoice $purchaseReturnInvoice)
    {
        $purchaseReturnInvoice->load(['supplier', 'warehouse', 'purchaseInvoice', 'stockVoucher', 'creator', 'items.material.unit']);

        $backUrl = BackNavigation::url();

        return $this->moduleView('warehouse.purchase-return-invoices.show', ['invoice' => $purchaseReturnInvoice, 'backUrl' => $backUrl]);
    }

    private function formOptions(): array
    {
        return [
            'suppliers'          => Supplier::where('status', true)->orderBy('name')->get(),
            'warehouses'         => Warehouse::where('status', true)->orderBy('name')->get(),
            'materials'          => Material::confirmed()->where('status', true)->orderBy('name')->get(),
            'materialCategories' => MaterialCategory::orderBy('name')->get(),
            'units'              => Unit::where('status', true)->orderBy('name')->get(),
        ];
    }
}
