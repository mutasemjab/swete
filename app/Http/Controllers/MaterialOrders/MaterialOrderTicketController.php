<?php

namespace App\Http\Controllers\MaterialOrders;

use App\Http\Controllers\ModuleController;
use App\Models\ExternalMaterialOrderTicket;
use App\Models\Material;
use App\Models\OrderResponsible;
use App\Services\MaterialOrderRouting;
use App\Models\MaterialOrderTicket;
use App\Models\MaterialOrderTicketQuote;
use App\Models\PriceQuote;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Support\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MaterialOrderTicketController extends ModuleController
{
    protected string $module = 'material_orders';

    public function index(Request $request)
    {
        $query = MaterialOrderTicket::with(['requester', 'project', 'priceQuote', 'items'])->visibleTo($request->user());

        if (in_array($request->channel, ['internal', 'external'], true)) {
            $query->forChannel($request->channel);
        }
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
            'priceQuotes' => PriceQuote::with('customer')->latest()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'channel' => ['sometimes', 'required', 'in:internal,external'],
            'description'              => ['nullable', 'string'],
            'project_id'               => ['nullable', 'exists:projects,id'],
            'price_quote_id'           => ['nullable', 'exists:price_quotes,id'],
            'photo'                    => ['nullable', 'image', 'max:5120'],
            'items'                    => ['nullable', 'array'],
            'items.*' => ['array:material_id,quantity,price,note'],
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
                'channel' => $request->input('channel', 'internal'),
                'number'       => MaterialOrderTicket::nextNumber(),
                'requested_by' => $request->user()->id,
                'description'  => $validated['description'] ?? null,
                'project_id'   => $validated['project_id'] ?? null,
                'price_quote_id' => $validated['price_quote_id'] ?? null,
                'photo_path'   => $request->hasFile('photo') ? FileStorage::store($request->file('photo'), 'material-order-tickets') : null,
                'status'       => 'open',
            ]);

            foreach ($validated['items'] ?? [] as $item) {
                $ticket->items()->create([...$item, 'channel' => $ticket->channel]);
            }

            $ticket->visibleUsers()->sync($validated['visible_user_ids'] ?? []);

            $this->notifyCreated($ticket, $validated['visible_user_ids'] ?? [], $request->has('channel'));

            return $ticket;
        });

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
            'channel' => ['sometimes', 'required', 'in:internal,external'],
            'item_ids'   => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'distinct', 'exists:price_quote_items,id'],
        ]);

        $items = $priceQuote->items()->with(['material', 'unit'])->whereIn('id', $validated['item_ids'])->get();
        abort_unless($items->count() === count($validated['item_ids']), 422);

        $description = $items->map(fn ($item) => trim(sprintf(
            '%s — %s %s',
            $item->material?->localized_name,
            rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.'),
            $item->unit?->localized_name
        )))->join("\n");

        $ticket = DB::transaction(function () use ($request, $priceQuote, $items, $description) {
            $ticket = MaterialOrderTicket::create([
                'channel' => $request->input('channel', 'internal'),
                'number'         => MaterialOrderTicket::nextNumber(),
                'requested_by'   => $request->user()->id,
                'description'    => $description,
                'price_quote_id' => $priceQuote->id,
                'status'         => 'open',
            ]);

            foreach ($items as $item) {
                $ticket->items()->create(['channel' => $ticket->channel, 'material_id' => $item->material_id, 'quantity' => $item->quantity]);
            }

            $this->notifyCreated($ticket, [], $request->has('channel'));

            return $ticket;
        });

        return redirect()->route('material-order-tickets.show', $ticket)->with('success', __('material_orders.ticket_added'));
    }

    public function show(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        abort_unless(
            MaterialOrderTicket::visibleTo($request->user())->whereKey($materialOrderTicket->id)->exists(),
            403
        );

        $materialOrderTicket->load(['reminder.attachments', 'items.reminderItem.features', 'requester', 'project', 'priceQuote.customer', 'items.material', 'visibleUsers', 'quotes.supplier', 'quotes.creator', 'purchaseOrder']);

        return $this->moduleView('material-orders.tickets.show', [
            'ticket' => $materialOrderTicket,
            'myChannel' => OrderResponsible::channelFor($request->user()),
            'internalOwner' => OrderResponsible::userId('internal'),
            'history' => DB::table('material_order_transfers as t')->join('users as sender', 'sender.id', '=', 't.sent_by')
                ->join('users as recipient', 'recipient.id', '=', 't.received_by')->where('t.ticket_id', $materialOrderTicket->id)
                ->orderByDesc('t.id')->get(['t.*', 'sender.name as sender', 'recipient.name as recipient']),
            'suppliers' => Supplier::where('status', true)->orderBy('name')->get(),
            'materials' => Material::confirmed()->where('status', true)->withSum('stocks', 'quantity')->orderBy('name')->get(),
            'users'     => User::where('status', true)->orderBy('name')->get(),
        ]);
    }

    public function transfer(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        $values = $request->validate([
            'channel' => ['required', 'in:internal,external'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        MaterialOrderRouting::transfer($materialOrderTicket, $request->user(), $values['channel'], $values['item_ids']);

        return redirect()->route('material-order-tickets.index')->with('success', __('material_orders.transferred'));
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
            $this->notifySharedUsers($materialOrderTicket, $newlyShared);
        }

        return back()->with('success', __('material_orders.ticket_visibility_updated'));
    }

    /** Structured requests move by selected line. Description-only tickets can be forwarded in full. */
    public function updateFulfillmentStatus(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        $validated = $request->validate([
            'fulfillment_status' => ['required', 'in:available,not_available,done,external_purchase'],
        ]);

        DB::transaction(function () use ($materialOrderTicket, $validated, $request) {
            $ticket = MaterialOrderTicket::whereKey($materialOrderTicket->id)->lockForUpdate()->firstOrFail();
            $owner = OrderResponsible::userId('internal');
            abort_if($owner && $owner !== (int) $request->user()->id, 403);
            abort_unless($ticket->isOpen(), 422);
            $status = $validated['fulfillment_status'];
            if ($ticket->items()->exists()) {
                abort_if($status === 'external_purchase'
                    || $ticket->items()->where('channel', 'external')->whereNull('purchase_request_id')->exists(), 422);
            } else {
                abort_unless($ticket->channel === 'internal', 422);
            }
            $wasExternal = $ticket->fulfillment_status === 'external_purchase';
            $ticket->update(['fulfillment_status' => $status]);
            if ($ticket->reminder_id && $status === 'done') {
                $ticket->reminder()->update(['status' => 'fulfilled', 'fulfilled_at' => now(), 'fulfilled_by' => $request->user()->id]);
            }
            if ($status === 'external_purchase' && ! $wasExternal) {
                if ($owner) {
                    $ticket->update(['channel' => 'external']);
                    MaterialOrderRouting::notify($ticket, 'external');
                } else {
                    $externalOrder = ExternalMaterialOrderTicket::create([
                        'ticket_id' => $ticket->id, 'created_by' => $request->user()->id,
                    ]);
                    $this->notifyExternalPurchasesOfficers($externalOrder);
                }
            } elseif (in_array($status, ['available', 'not_available', 'done'], true)) {
                $this->notifyRequesterOfReply($ticket, $request->user(), $status);
            }
        });

        return back()->with('success', __('material_orders.ticket_fulfillment_status_updated'));
    }

    /** Any warehouse.view holder can log a supplier's quote against an open ticket. */
    public function storeQuote(Request $request, MaterialOrderTicket $materialOrderTicket)
    {
        MaterialOrderRouting::forDocument($materialOrderTicket->id, 'internal', $request->user());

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

        $this->notifyRequesterOfQuote($materialOrderTicket, $request->user());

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
        MaterialOrderRouting::forDocument($materialOrderTicket->id, 'internal', request()->user());
        abort_unless((int) $quote->ticket_id === $materialOrderTicket->id, 404);

        return redirect()->route('purchase-orders.create', [
            'ticket_id' => $materialOrderTicket->id,
            'quote_id'  => $quote->id,
            'back'      => route('material-order-tickets.show', $materialOrderTicket),
        ]);
    }

    private function notifyCreated(MaterialOrderTicket $ticket, array $shared, bool $channelProvided): void
    {
        if ($channelProvided || OrderResponsible::query()->exists()) {
            $recipient = MaterialOrderRouting::notify($ticket, $ticket->channel);
            $shared = array_diff($shared, [$recipient]);
        } else {
            // Preserve the original recipient list for unconfigured, older forms.
            $shared = array_merge($shared, User::permission('warehouse.view')->where('status', true)->pluck('id')->all());
        }

        $this->notifySharedUsers($ticket, $shared);
    }

    private function notifySharedUsers(MaterialOrderTicket $ticket, array $shared): void
    {
        $key = 'material_order_ticket:'.$ticket->id;
        foreach (array_diff(array_unique($shared), [$ticket->requested_by]) as $userId) {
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

    /** Lets the requester know someone actually looked at their ticket and what they said. */
    private function notifyRequesterOfReply(MaterialOrderTicket $ticket, User $responder, string $status): void
    {
        if ((int) $ticket->requested_by === (int) $responder->id) {
            return;
        }

        DB::table('maintenance_notifications')->insertOrIgnore([
            'user_id' => $ticket->requested_by,
            'dedupe_key' => 'ticket_fulfillment_reply:'.$ticket->id.':'.Str::random(12),
            'kind' => 'ticket_fulfillment_reply',
            'data' => json_encode([
                'ticket_id' => $ticket->id, 'number' => $ticket->number,
                'responder' => $responder->name,
                'status'    => __('material_orders.ticket_fulfillment_status_'.$status),
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Lets the requester know a supplier quote landed on their ticket. */
    private function notifyRequesterOfQuote(MaterialOrderTicket $ticket, User $responder): void
    {
        if ((int) $ticket->requested_by === (int) $responder->id) {
            return;
        }

        DB::table('maintenance_notifications')->insertOrIgnore([
            'user_id' => $ticket->requested_by,
            'dedupe_key' => 'ticket_quote_added:'.$ticket->id.':'.Str::random(12),
            'kind' => 'ticket_quote_added',
            'data' => json_encode([
                'ticket_id' => $ticket->id, 'number' => $ticket->number,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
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
