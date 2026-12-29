<?php

namespace App\Services;

use App\Models\MaterialOrderTicket;
use App\Models\OrderResponsible;
use App\Models\PurchaseRequestReminder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MaterialOrderRouting
{
    public static function linkProjectRequest(PurchaseRequestReminder $reminder, string $channel): MaterialOrderTicket
    {
        $ticket = MaterialOrderTicket::firstOrNew(['reminder_id' => $reminder->id]);
        if (! $ticket->exists) {
            $ticket->fill([
                'number' => MaterialOrderTicket::nextNumber(), 'requested_by' => $reminder->requested_by,
                'status' => 'open', 'channel' => $channel,
            ]);
        }
        $ticket->project_id = $reminder->project_id;
        $ticket->save();
        $ticket->items()->delete();
        foreach ($reminder->items()->get() as $line) {
            $ticket->items()->create([
                'reminder_item_id' => $line->id, 'material_id' => $line->material_id,
                'quantity' => $line->quantity, 'price' => $line->unit_price, 'channel' => $ticket->channel,
            ]);
        }
        self::notify($ticket, $ticket->channel);

        return $ticket;
    }

    public static function recipient(string $channel): int
    {
        $id = OrderResponsible::userId($channel);
        if (! $id || ! User::whereKey($id)->where('status', true)->exists()) {
            throw ValidationException::withMessages(['channel' => __('material_orders.unassigned')]);
        }
        return $id;
    }

    public static function notify(MaterialOrderTicket $ticket, string $channel): int
    {
        $id = self::recipient($channel);
        DB::table('maintenance_notifications')->insert([
            'user_id' => $id, 'kind' => 'material_routed', 'dedupe_key' => 'material_routed:'.Str::uuid(),
            'data' => json_encode(['ticket_id' => $ticket->id, 'number' => $ticket->number,
                'channel' => __('material_orders.'.$channel)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    public static function transfer(MaterialOrderTicket $ticket, User $user, string $to, array $ids): void
    {
        DB::transaction(function () use ($ticket, $user, $to, $ids) {
            $ticket = MaterialOrderTicket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $from = $to === 'internal' ? 'external' : 'internal';
            abort_unless(OrderResponsible::userId($from) === (int) $user->id, 403);
            $lines = $ticket->items()->whereIn('id', $ids)->where('channel', $from)
                ->whereNull('purchase_order_id')->whereNull('purchase_request_id')->lockForUpdate()->get();
            if (! $ticket->isOpen() || $ticket->fulfillment_status === 'done' || $lines->count() !== count($ids)) {
                throw ValidationException::withMessages(['item_ids' => __('material_orders.invalid_transfer')]);
            }

            $recipient = self::notify($ticket, $to);
            foreach ($lines as $line) {
                DB::table('material_order_transfers')->insert([
                    'ticket_id' => $ticket->id, 'item_id' => $line->id, 'from_channel' => $from, 'to_channel' => $to,
                    'sent_by' => $user->id, 'received_by' => $recipient, 'created_at' => now(),
                ]);
                $line->update(['channel' => $to]);
            }
            $ticket->update(['fulfillment_status' => null]);
        });
    }

    /** The same subset is used to prefill and, under a row lock, to complete the document. */
    public static function forDocument(int $id, string $channel, User $user, ?array $submitted = null): MaterialOrderTicket
    {
        $ticket = MaterialOrderTicket::whereKey($id)->when($submitted !== null, fn ($q) => $q->lockForUpdate())->firstOrFail();
        $owner = OrderResponsible::userId($channel);
        abort_unless($owner ? $owner === (int) $user->id : $channel === 'internal' && $user->can('warehouse.view'), 403);

        $lines = $ticket->items()->where('channel', $channel)->whereNull('purchase_order_id')
            ->whereNull('purchase_request_id')->with('material', 'reminderItem.features')->get();
        $signature = fn ($items) => collect($items)->map(fn ($row) => (int) $row['material_id'].'/'.number_format($row['quantity'], 3, '.', ''))
            ->sort()->values()->all();
        if (! $ticket->isOpen() || $ticket->fulfillment_status === 'done'
            || ($lines->isEmpty() && ($ticket->items()->exists() || $ticket->channel !== $channel))
            || ($submitted !== null && $lines->isNotEmpty() && $signature($submitted) !== $signature($lines))) {
            throw ValidationException::withMessages(['items' => __('material_orders.invalid_transfer')]);
        }

        return $ticket->setRelation('items', $lines);
    }

    public static function complete(MaterialOrderTicket $ticket, string $column, int $documentId): void
    {
        $ticket->items()->whereKey($ticket->items->modelKeys())->update([$column => $documentId]);
        $pending = $ticket->items()->whereNull('purchase_order_id')->whereNull('purchase_request_id')->exists();
        $ticket->update([
            'status' => $pending ? 'open' : 'converted',
            'purchase_order_id' => $column === 'purchase_order_id' ? $documentId : $ticket->purchase_order_id,
        ]);
        if (! $pending && $ticket->reminder_id) {
            $ticket->reminder()->update(['status' => 'fulfilled', 'fulfilled_by' => auth()->id(), 'fulfilled_at' => now()]);
        }
    }
}
