<?php

namespace App\Http\Controllers\Tenders;

use App\Http\Controllers\ModuleController;
use App\Models\AnalysisNote;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalysisNoteController extends ModuleController
{
    protected string $module = 'price_analyses';

    public function index()
    {
        return $this->moduleView('tenders.price-analyses.notes', [
            'notes' => AnalysisNote::orderBy('number')->get(),
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new AnalysisNote);
    }

    public function update(Request $request, AnalysisNote $analysisNote)
    {
        return $this->save($request, $analysisNote);
    }

    private function save(Request $request, AnalysisNote $note)
    {
        $values = $request->validateWithBag('note'.$note->id, [
            'number' => ['required', 'string', 'max:40', Rule::unique('analysis_notes')->ignore($note)],
            'title' => ['required', 'string', 'max:500'],
            'active' => ['boolean'],
        ]);
        $note->fill($values)->save();

        return back()->with('success', __('analyses.saved'));
    }
}
