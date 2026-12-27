<?php

namespace App\Http\Controllers\MaterialOrders;

use App\Http\Controllers\ModuleController;
use App\Models\Material;
use App\Models\MaterialOrderTicket;
use App\Models\MaterialOrderTicketQuote;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Support\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaterialOrderTicketController extends ModuleController
{
    protected string $module = 'material_orders';

    public function index(Request $request)
    {
        $query = MaterialOrderTicket::with(['requester', 'project'])->visibleTo($request->user());

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $tickets = $query->latest()->paginate(20)->withQueryString();

        return $this->moduleView('material-orders.tickets.index', compact('tickets'));
    }

    public function create()
    {
        return $this->moduleView('material-orders.tickets.create', [
            'materials' => Material::confirmed()->where('status', true)->orderBy('name')->get(),
            'users'     => User::where('status', true)->orderBy('name')->get(),
            'projects'  => Project::where('status', 'active')->orderByDesc('created_at')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'description'              => ['nullable', 'string'],
            'project_id'               => ['nullable', 'exists:projects,id'],
            'photo'                    => ['nullable', 'image', 'max:5120'],
            'items'                    => ['nullable', 'array'],
            'items.*.material_id'      => ['required', 'exists:materials,id'],
            'items.*.quantity'         => ['required', 'numeric', 'min:0.001'],
            'items.*.note'             => ['nullable', 'string', 'max:255'],
            'visible_user_ids'         => ['array'],
            'visible_user_ids.*'       => ['exists:users,id'],
        ]);

        if (empty($validated['description']) && empty($validated['items']) && ! $request->hasFile('photo')) {
            return back()->withErrors(['description' => __('material_orders.ticket_needs_content')])->withInput();
        }

        $ticket = DB::transaction(function () use ($request, $validated) {
            $ticket = MaterialOrderTicket::create([
                'number'       => MaterialOrderTicket::nextNumber(),
                'requested_by' => $request->user()->id,
                'description'  => $validated['description'] ?? null,
                'project_id'   => $validated['project_id'] ?? null,
                'photo_path'   => $request->hasFile('photo') ? FileStorage::store($request->file('photo'), 'material-order-tickets') : null,
                'status'       => 'open',
            ]);

            foreach ($validated['items'] ?? [] as $item) {
                $ticket->items()->create($item);
            }

            $ticket->visibleUsers()->sync($validated['visible_user_ids'] ?? []);

            return $ticket;
        });

        $this->notifyWarehouseViewers($ticket);

        return redirect()->route('material-order-tickets.show', [$ticket, 'back' => $request->input('back')])
            ->with('success', __('material_orders.ticket_added'));
    }

    public function show(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        abort_unless(
            MaterialOrderTicket::visibleTo($request->user())->whereKey($materialOrderTicket->id)->exists(),
            403
        );

        $materialOrderTicket->load(['requester', 'project', 'items.material', 'visibleUsers', 'quotes.supplier', 'quotes.creator', 'purchaseOrder']);

        return $this->moduleView('material-orders.tickets.show', [
            'ticket'    => $materialOrderTicket,
            'suppliers' => Supplier::where('status', true)->orderBy('name')->get(),
        ]);
    }

    /** Any warehouse.view holder can log a supplier's quote against an open ticket. */
    public function storeQuote(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        abort_unless($materialOrderTicket->isOpen(), 422);

        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'amount'      => ['required', 'numeric', 'min:0'],
            'file'        => ['nullable', 'file', 'max:5120'],
            'note'        => ['nullable', 'string', 'max:1000'],
        ]);

        $materialOrderTicket->quotes()->create([
            'supplier_id' => $validated['supplier_id'],
            'amount'      => $validated['amount'],
            'file_path'   => $request->hasFile('file') ? FileStorage::store($request->file('file'), 'material-order-ticket-quotes') : null,
            'note'        => $validated['note'] ?? null,
            'created_by'  => $request->user()->id,
        ]);

        return back()->with('success', __('material_orders.quote_added'));
    }

    /**
     * Hands a chosen quote's supplier off to a brand-new Purchase Order, prefilled with this
     * ticket's own requested items — see PurchaseOrderController::create()'s ?ticket_id= handling.
     * Mirrors the existing ?purchase_order_id= prefill PurchaseInvoiceController::create() already
     * does from a Purchase Order.
     */
    public function convertQuoteToPurchaseOrder(MaterialOrderTicket $materialOrderTicket, MaterialOrderTicketQuote $quote)
    {
        abort_unless($materialOrderTicket->isOpen(), 422);
        abort_unless((int) $quote->ticket_id === $materialOrderTicket->id, 404);

        return redirect()->route('purchase-orders.create', [
            'ticket_id' => $materialOrderTicket->id,
            'quote_id'  => $quote->id,
            'back'      => route('material-order-tickets.show', $materialOrderTicket),
        ]);
    }

    /**
     * Item 10's "everyone with warehouse.view" notification pattern, reused here for the only
     * generic notification bell/inbox this app has (see App\Support\MaintenanceNotifications::
     * notifyMaterialsRequested() for the sibling case) — excludes the requester, who already knows.
     */
    private function notifyWarehouseViewers(MaterialOrderTicket $ticket): void
    {
        $key = 'material_order_ticket:'.$ticket->id;

        $userIds = User::permission('warehouse.view')->where('status', true)
            ->where('id', '!=', $ticket->requested_by)->pluck('id');

        foreach ($userIds as $userId) {
            DB::table('maintenance_notifications')->insertOrIgnore([
                'user_id' => $userId, 'dedupe_key' => $key, 'kind' => 'material_order_ticket_created',
                'data' => json_encode([
                    'ticket_id' => $ticket->id, 'number' => $ticket->number,
                    'requester' => $ticket->requester?->name,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
