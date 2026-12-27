<?php

namespace App\Http\Controllers\MaterialOrders;

use App\Http\Controllers\ModuleController;
use App\Models\ExternalMaterialOrderTicket;
use App\Models\Material;
use App\Models\MaterialOrderTicket;
use App\Models\MaterialOrderTicketQuote;
use App\Models\PriceQuote;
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
        $query = MaterialOrderTicket::with(['requester', 'project', 'priceQuote'])->visibleTo($request->user());

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $tickets = $query->latest()->paginate(20)->withQueryString();

        return $this->moduleView('material-orders.tickets.index', compact('tickets'));
    }

    public function create()
    {
        return $this->moduleView('material-orders.tickets.create', [
            'materials' => Material::confirmed()->where('status', true)->withSum('stocks', 'quantity')->orderBy('name')->get(),
            'users'     => User::where('status', true)->orderBy('name')->get(),
            'projects'  => Project::where('status', 'active')->orderByDesc('created_at')->get(),
            'priceQuotes' => PriceQuote::with('customer')->latest()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'description'              => ['nullable', 'string'],
            'project_id'               => ['nullable', 'exists:projects,id'],
            'price_quote_id'           => ['nullable', 'exists:price_quotes,id'],
            'photo'                    => ['nullable', 'image', 'max:5120'],
            'items'                    => ['nullable', 'array'],
            'items.*.material_id'      => ['required', 'exists:materials,id'],
            'items.*.quantity'         => ['required', 'numeric', 'min:0.001'],
            'items.*.price'            => ['nullable', 'numeric', 'min:0'],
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
                'price_quote_id' => $validated['price_quote_id'] ?? null,
                'photo_path'   => $request->hasFile('photo') ? FileStorage::store($request->file('photo'), 'material-order-tickets') : null,
                'status'       => 'open',
            ]);

            foreach ($validated['items'] ?? [] as $item) {
                $ticket->items()->create($item);
            }

            $ticket->visibleUsers()->sync($validated['visible_user_ids'] ?? []);

            return $ticket;
        });

        $this->notifyWarehouseViewers($ticket, $validated['visible_user_ids'] ?? []);

        return redirect()->route('material-order-tickets.show', [$ticket, 'back' => $request->input('back')])
            ->with('success', __('material_orders.ticket_added'));
    }

    /**
     * "طلب المواد" on a price quote's own page — pick a subset of its line items and spin up a
     * ticket from them, linked back to this quote. Also fills the structured item rows (not just
     * the description) so MaterialOrderTicketController::convertQuoteToPurchaseOrder()'s prefill
     * still works for tickets created this way.
     */
    public function storeFromPriceQuote(Request $request, PriceQuote $priceQuote)
    {
        $validated = $request->validate([
            'item_ids'   => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'exists:price_quote_items,id'],
        ]);

        $items = $priceQuote->items()->with(['material', 'unit'])->whereIn('id', $validated['item_ids'])->get();
        abort_if($items->isEmpty(), 422);

        $description = $items->map(fn ($item) => trim(sprintf(
            '%s — %s %s',
            $item->material?->localized_name,
            rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.'),
            $item->unit?->localized_name
        )))->join("\n");

        $ticket = DB::transaction(function () use ($request, $priceQuote, $items, $description) {
            $ticket = MaterialOrderTicket::create([
                'number'         => MaterialOrderTicket::nextNumber(),
                'requested_by'   => $request->user()->id,
                'description'    => $description,
                'price_quote_id' => $priceQuote->id,
                'status'         => 'open',
            ]);

            foreach ($items as $item) {
                $ticket->items()->create(['material_id' => $item->material_id, 'quantity' => $item->quantity]);
            }

            return $ticket;
        });

        $this->notifyWarehouseViewers($ticket);

        return redirect()->route('material-order-tickets.show', $ticket)->with('success', __('material_orders.ticket_added'));
    }

    public function show(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        abort_unless(
            MaterialOrderTicket::visibleTo($request->user())->whereKey($materialOrderTicket->id)->exists(),
            403
        );

        $materialOrderTicket->load(['requester', 'project', 'priceQuote.customer', 'items.material', 'visibleUsers', 'quotes.supplier', 'quotes.creator', 'purchaseOrder']);

        return $this->moduleView('material-orders.tickets.show', [
            'ticket'    => $materialOrderTicket,
            'suppliers' => Supplier::where('status', true)->orderBy('name')->get(),
            'materials' => Material::confirmed()->where('status', true)->withSum('stocks', 'quantity')->orderBy('name')->get(),
            'users'     => User::where('status', true)->orderBy('name')->get(),
        ]);
    }

    /** The requester (to loop someone else in) or any warehouse.view holder (handling fulfillment). */
    public function updateVisibility(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        abort_unless(
            $materialOrderTicket->requested_by === $request->user()->id || $request->user()->can('warehouse.view'),
            403
        );

        $validated = $request->validate([
            'visible_user_ids'   => ['array'],
            'visible_user_ids.*' => ['exists:users,id'],
        ]);

        $before = $materialOrderTicket->visibleUsers()->pluck('users.id')->all();
        $after  = $validated['visible_user_ids'] ?? [];
        $materialOrderTicket->visibleUsers()->sync($after);

        $newlyShared = array_diff($after, $before);
        if (! empty($newlyShared)) {
            $this->notifyWarehouseViewers($materialOrderTicket, $newlyShared);
        }

        return back()->with('success', __('material_orders.ticket_visibility_updated'));
    }

    /**
     * Any warehouse.view holder triages a ticket: available / not available / done, or hand it
     * off to external purchases — which spins up a blank line on the dedicated external-purchase
     * list (see ExternalMaterialOrderTicketController) for whoever handles that to fill in.
     */
    public function updateFulfillmentStatus(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        $validated = $request->validate([
            'fulfillment_status' => ['required', 'in:available,not_available,done,external_purchase'],
        ]);

        $wasExternal = $materialOrderTicket->fulfillment_status === 'external_purchase';
        $materialOrderTicket->update(['fulfillment_status' => $validated['fulfillment_status']]);

        if ($validated['fulfillment_status'] === 'external_purchase' && ! $wasExternal) {
            $externalOrder = ExternalMaterialOrderTicket::create([
                'ticket_id'  => $materialOrderTicket->id,
                'created_by' => $request->user()->id,
            ]);
            $this->notifyExternalPurchasesOfficers($externalOrder);
        }

        return back()->with('success', __('material_orders.ticket_fulfillment_status_updated'));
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

    /** warehouse.view holders (fulfillment) plus anyone explicitly shared on the ticket, e.g. via visible_user_ids. */
    private function notifyWarehouseViewers(MaterialOrderTicket $ticket, array $extraUserIds = []): void
    {
        $key = 'material_order_ticket:'.$ticket->id;

        $userIds = User::permission('warehouse.view')->where('status', true)->pluck('id')
            ->merge($extraUserIds)
            ->unique()
            ->reject(fn ($id) => $id === $ticket->requested_by);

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

    /** Only external_purchases_officer holders — this is the one thing they need to know about. */
    private function notifyExternalPurchasesOfficers(ExternalMaterialOrderTicket $externalOrder): void
    {
        if (! \Spatie\Permission\Models\Role::where(['name' => 'external_purchases_officer', 'guard_name' => 'web'])->exists()) {
            return;
        }

        $key = 'external_material_order_ticket:'.$externalOrder->id;

        foreach (User::role('external_purchases_officer')->where('status', true)->pluck('id') as $userId) {
            DB::table('maintenance_notifications')->insertOrIgnore([
                'user_id' => $userId, 'dedupe_key' => $key, 'kind' => 'external_purchase_ticket',
                'data' => json_encode([
                    'external_order_id' => $externalOrder->id,
                    'number'            => $externalOrder->ticket?->number,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
