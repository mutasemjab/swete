<?php

namespace App\Http\Controllers;

use App\Models\OrderResponsible;
use App\Models\PriceAnalysis;
use App\Models\PriceAnalysisItem;
use App\Models\X8;
use App\Support\BackNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class X8Controller extends ModuleController
{
    protected string $module = 'x8';

    public function index(Request $request)
    {
        $query = X8::query()
            ->where('is_current', true)
            ->has('items')
            ->whereHas('priceAnalysis', fn ($q) => $q->where('is_current', true)->where('linked_type', 'tender'))
            ->with(['priceAnalysis', 'items']);

        if ($request->filled('search')) {
            $query->where('number', 'like', '%' . $request->input('search') . '%');
        }

        $headers = $query->latest('id')->paginate(20)->withQueryString();

        $this->resolveLinkedTenders($headers->getCollection());

        return $this->moduleView('x8.index', compact('headers'));
    }

    public function create()
    {
        $analyses = PriceAnalysis::where('linked_type', 'tender')->where('is_current', true)
            ->has('items')->whereDoesntHave('x8.items')->latest('id')->get();

        return $this->moduleView('x8.create', compact('analyses'));
    }

    public function show(X8 $x8)
    {
        $x8->load(['priceAnalysis', 'items.item.material', 'versions']);
        abort_if($x8->is_current && $x8->items->isEmpty(), 404);
        $this->resolveLinkedTenders(collect([$x8]));

        $backUrl = BackNavigation::url();
        $canApprove = OrderResponsible::userId('external') === (int) auth()->id();

        return $this->moduleView('x8.show', compact('x8', 'backUrl', 'canApprove'));
    }

    public function approve(Request $request, PriceAnalysisItem $item)
    {
        return $this->decide($request, $item, 'approved');
    }

    public function reject(Request $request, PriceAnalysisItem $item)
    {
        return $this->decide($request, $item, 'rejected');
    }

    private function decide(Request $request, PriceAnalysisItem $item, string $status)
    {
        abort_unless(OrderResponsible::userId('external') === (int) $request->user()->id, 403);
        $values = $request->validate([
            'x8_item_id' => ['required', 'integer'],
            'version' => ['required', 'integer'],
            'granted_discount_percent' => [$status === 'rejected' ? 'required' : 'nullable', 'numeric', 'between:0,100', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        DB::transaction(function () use ($request, $item, $status, $values) {
            $analysis = PriceAnalysis::whereKey($item->price_analysis_id)->where('is_current', true)
                ->where('linked_type', 'tender')->lockForUpdate()->firstOrFail();
            $header = $analysis->x8()->lockForUpdate()->firstOrFail();
            $entry = $header->items()->whereKey($values['x8_item_id'])->where('price_analysis_item_id', $item->id)
                ->where('approval_status', 'pending')->lockForUpdate()->firstOrFail();
            if ($header->version != $values['version'] || $entry->required_discount_percent === null) {
                throw ValidationException::withMessages(['x8' => __('x8.stale')]);
            }

            $header->archiveCurrentVersion();
            $percent = $status === 'approved' ? $entry->required_discount_percent : $values['granted_discount_percent'];
            $entry->update([
                'approval_status' => $status,
                'granted_discount_percent' => $percent,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ]);
        });

        return back()->with('success', __('x8.item_'.$status));
    }

    /**
     * PriceAnalysis::linked() is a convention-based relation (branches on linked_type), not a real
     * Eloquent relation — eager-loading it via with() silently resolves to null, so it's set
     * manually per analysis instead (same fix already applied elsewhere for this relation).
     */
    private function resolveLinkedTenders($headers): void
    {
        $headers->each(function ($x8) {
            if ($x8->priceAnalysis) {
                $x8->priceAnalysis->setRelation('linked', $x8->priceAnalysis->linked()->first());
            }
        });
    }
}
