<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_order_tickets', function (Blueprint $table) {
            $table->string('channel', 10)->default('internal');
            $table->foreignId('reminder_id')->nullable()->unique()->constrained('purchase_request_reminders')->cascadeOnDelete();
        });
        Schema::table('material_order_ticket_items', function (Blueprint $table) {
            $table->string('channel', 10)->default('internal')->index();
            $table->foreignId('reminder_item_id')->nullable()->constrained('purchase_request_reminder_items')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('purchase_request_id')->nullable()->constrained('purchase_requests')->restrictOnDelete();
        });
        Schema::create('material_order_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('material_order_tickets')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('material_order_ticket_items')->restrictOnDelete();
            $table->string('from_channel', 10);
            $table->string('to_channel', 10);
            $table->foreignId('sent_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });

        DB::table('material_order_tickets')->where('fulfillment_status', 'external_purchase')->update(['channel' => 'external']);
        DB::table('material_order_ticket_items')->whereIn('ticket_id', DB::table('material_order_tickets')
            ->where('channel', 'external')->select('id'))->update(['channel' => 'external']);

        // Keep project attachments and features on their original records.
        foreach (DB::table('purchase_request_reminders')->orderBy('id')->cursor() as $source) {
            $ticketId = DB::table('material_order_tickets')->insertGetId([
                'number' => 'PRR-'.$source->id, 'reminder_id' => $source->id, 'channel' => 'external',
                'project_id' => $source->project_id, 'requested_by' => $source->requested_by,
                'status' => $source->status === 'fulfilled' ? 'converted' : 'open',
                'created_at' => $source->created_at, 'updated_at' => $source->updated_at,
            ]);
            foreach (DB::table('purchase_request_reminder_items')->where('purchase_request_reminder_id', $source->id)->get() as $line) {
                DB::table('material_order_ticket_items')->insert([
                    'ticket_id' => $ticketId, 'reminder_item_id' => $line->id, 'material_id' => $line->material_id,
                    'quantity' => $line->quantity, 'price' => $line->unit_price, 'channel' => 'external',
                    'purchase_request_id' => $source->purchase_request_id, 'created_at' => $line->created_at, 'updated_at' => $line->updated_at,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('material_order_transfers');
        DB::table('material_order_tickets')->whereNotNull('reminder_id')->delete();
        Schema::table('material_order_ticket_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_order_id');
            $table->dropConstrainedForeignId('purchase_request_id');
            $table->dropConstrainedForeignId('reminder_item_id');
            $table->dropIndex(['channel']);
            $table->dropColumn('channel');
        });
        Schema::table('material_order_tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reminder_id');
            $table->dropColumn('channel');
        });
    }
};
