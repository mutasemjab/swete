<?php

namespace App\Http\Controllers\MaterialOrders;

use App\Http\Controllers\ModuleController;
use App\Models\ExternalMaterialOrderTicket;
use Illuminate\Http\Request;

class ExternalMaterialOrderTicketController extends ModuleController
{
    protected string $module = 'material_orders';

    public function index()
    {
        $externalOrders = ExternalMaterialOrderTicket::with('ticket')->latest()->get();

        return $this->moduleView('material-orders.external-tickets.index', compact('externalOrders'));
    }

    public function update(Request $request, ExternalMaterialOrderTicket $externalMaterialOrderTicket)
    {
        $validated = $request->validate([
            'item'             => ['nullable', 'string', 'max:255'],
            'location'         => ['nullable', 'string', 'max:255'],
            'spare_part_name'  => ['nullable', 'string', 'max:255'],
            'part_number'      => ['nullable', 'string', 'max:255'],
            'list_price'       => ['nullable', 'numeric', 'min:0'],
            'qty'              => ['nullable', 'numeric', 'min:0'],
            'total'            => ['nullable', 'numeric', 'min:0'],
            'lead_time'        => ['nullable', 'string', 'max:255'],
            'sc'               => ['nullable', 'string', 'max:255'],
            'state'            => ['nullable', 'string', 'max:255'],
        ]);

        $externalMaterialOrderTicket->update($validated);

        return back()->with('success', __('material_orders.external_ticket_updated'));
    }
}
