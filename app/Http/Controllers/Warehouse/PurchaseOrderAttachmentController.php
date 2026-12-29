<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderAttachment;
use App\Support\FileStorage;
use Illuminate\Http\Request;

class PurchaseOrderAttachmentController extends Controller
{
    public function store(Request $request, PurchaseOrder $purchaseOrder)
    {
        $validated = $request->validate([
            'file'  => ['required', 'file', 'max:20480'],
            'label' => ['nullable', 'string', 'max:150'],
        ]);

        $purchaseOrder->attachments()->create([
            'path'          => FileStorage::store($validated['file'], 'purchase-orders'),
            'original_name' => $validated['file']->getClientOriginalName(),
            'label'         => $validated['label'] ?? null,
            'created_by'    => $request->user()->id,
        ]);

        return back()->with('success', __('warehouse.attachment_added'));
    }

    public function destroy(PurchaseOrder $purchaseOrder, PurchaseOrderAttachment $attachment)
    {
        abort_unless($attachment->purchase_order_id === $purchaseOrder->id, 404);

        FileStorage::delete($attachment->path);
        $attachment->delete();

        return back()->with('success', __('warehouse.attachment_deleted'));
    }
}
