<?php

namespace App\Http\Controllers\Tenders;

use App\Http\Controllers\ModuleController;
use App\Models\Material;
use App\Models\Project;
use App\Models\PurchaseRequestReminder;
use App\Services\MaterialOrderRouting;
use Illuminate\Support\Facades\DB;
use App\Support\BackNavigation;
use App\Support\FileStorage;
use Illuminate\Http\Request;

class PurchaseRequestReminderController extends ModuleController
{
    protected string $module = 'projects';

    public function index()
    {
        return redirect()->route('material-order-tickets.index');
    }

    public function create()
    {
        return $this->moduleView('tenders.purchase-request-reminders.create', [
            ...$this->formOptions(),
            'reminder' => null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request, true);
        MaterialOrderRouting::recipient($validated['channel']);

        $ticket = DB::transaction(function () use ($validated, $request) {
            $reminder = PurchaseRequestReminder::create([
                'project_id'   => $validated['project_id'],
                'status'       => 'pending',
                'requested_by' => $request->user()->id,
            ]);

            foreach ($validated['attachments'] as $row) {
                $reminder->attachments()->create([
                    'path'          => FileStorage::store($row['file'], 'purchase-request-reminders'),
                    'original_name' => $row['file']->getClientOriginalName(),
                    'created_by'    => $request->user()->id,
                ]);
            }

            $this->syncItems($reminder, $validated['items']);

            return MaterialOrderRouting::linkProjectRequest($reminder, $validated['channel']);
        });

        return redirect()->route('material-order-tickets.show', [$ticket, 'back' => $request->input('back')])
            ->with('success', __('tenders.reminder_added'));
    }

    public function show(Request $request, PurchaseRequestReminder $purchaseRequestReminder)
    {
        $purchaseRequestReminder->load(['project.customer', 'requester', 'fulfiller', 'purchaseRequest', 'items.material.unit', 'items.features', 'attachments']);

        $backUrl = BackNavigation::url();

        return $this->moduleView('tenders.purchase-request-reminders.show', ['reminder' => $purchaseRequestReminder, 'backUrl' => $backUrl]);
    }

    public function edit(Request $request, PurchaseRequestReminder $purchaseRequestReminder)
    {
        abort_unless($purchaseRequestReminder->isEditable(), 403, __('tenders.reminder_locked'));

        $purchaseRequestReminder->load('items.features');

        $backUrl = BackNavigation::url([$purchaseRequestReminder], 'purchase-request-reminders.show');

        return $this->moduleView('tenders.purchase-request-reminders.edit', [
            ...$this->formOptions(),
            'reminder' => $purchaseRequestReminder,
            'backUrl'  => $backUrl,
        ]);
    }

    public function update(Request $request, PurchaseRequestReminder $purchaseRequestReminder)
    {
        abort_unless($purchaseRequestReminder->isEditable(), 403, __('tenders.reminder_locked'));

        $validated = $this->validated($request);

        DB::transaction(function () use ($purchaseRequestReminder, $validated) {
            $purchaseRequestReminder->ticket()->lockForUpdate()->first();
            $purchaseRequestReminder->refresh();
            abort_unless($purchaseRequestReminder->isEditable(), 403, __('tenders.reminder_locked'));
            $purchaseRequestReminder->update(['project_id' => $validated['project_id']]);
            $this->syncItems($purchaseRequestReminder, $validated['items']);
            MaterialOrderRouting::linkProjectRequest($purchaseRequestReminder, 'external');
        });

        return redirect()->route('purchase-request-reminders.show', [$purchaseRequestReminder, 'back' => $request->input('back')])
            ->with('success', __('tenders.reminder_updated'));
    }

    public function destroy(PurchaseRequestReminder $purchaseRequestReminder)
    {
        abort_unless($purchaseRequestReminder->isEditable(), 403, __('tenders.reminder_locked'));

        DB::transaction(function () use ($purchaseRequestReminder) {
            $purchaseRequestReminder->ticket()->lockForUpdate()->first();
            abort_unless($purchaseRequestReminder->refresh()->isEditable(), 403, __('tenders.reminder_locked'));
            $purchaseRequestReminder->delete();
        });

        return redirect()->route('purchase-request-reminders.index')
            ->with('success', __('tenders.reminder_deleted'));
    }

    private function formOptions(): array
    {
        $projects = Project::where('status', 'active')->orderByDesc('created_at')->get();

        return [
            'projects'  => $projects,
            'materials' => Material::confirmed()->where('status', true)->orderBy('name')->get(),
            // So the create/edit form can offer "pick from this project's own line items" instead
            // of making the requester re-type materials the project already has priced — keyed by
            // project id, read reactively once the project select changes (see _form.blade.php).
            'projectItems' => $projects->mapWithKeys(fn ($project) => [
                $project->id => $project->quoteItems()->map(fn ($item) => [
                    'material_id' => $item->material_id,
                    'name'        => $item->material?->localized_name,
                    'quantity'    => (float) $item->quantity,
                    'unit_price'  => (float) $item->unit_price,
                ])->values(),
            ]),
        ];
    }

    private function validated(Request $request, bool $isCreate = false): array
    {
        $rules = [
            'project_id'              => ['required', 'exists:projects,id'],
            'items'                   => ['required', 'array', 'min:1'],
            'items.*.material_id'     => ['required', 'exists:materials,id'],
            'items.*.quantity'        => ['required', 'numeric', 'min:0.001'],
            'items.*.ercd'            => ['nullable', 'string', 'max:150'],
            'items.*.unit_price'      => ['nullable', 'numeric', 'min:0'],
            'items.*.features'        => ['array'],
            'items.*.features.*'      => ['nullable', 'string', 'max:255'],
        ];

        // Attachments are only ever submitted bundled with the CREATE form — editing a reminder's
        // attachments afterward goes through its own dedicated add/remove endpoint (see
        // PurchaseRequestReminderAttachmentController), since a <input type="file"> can't be
        // pre-filled with an already-uploaded file the way a text/url field could.
        if ($isCreate) {
            $rules['channel'] = ['required', 'in:internal,external'];
            $rules['attachments']         = ['required', 'array', 'min:1'];
            $rules['attachments.*.file']  = ['required', 'file', 'max:20480'];
        }

        return $request->validate($rules);
    }

    private function syncItems(PurchaseRequestReminder $reminder, array $items): void
    {
        $reminder->items()->delete();

        foreach ($items as $item) {
            $features = $item['features'] ?? [];
            unset($item['features']);

            $item['total'] = filled($item['unit_price'] ?? null) ? $item['quantity'] * $item['unit_price'] : null;

            $createdItem = $reminder->items()->create($item);

            foreach (array_filter($features, fn ($value) => filled($value)) as $value) {
                $createdItem->features()->create(['value' => $value]);
            }
        }
    }
}
