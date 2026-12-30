<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One filled-out report — its `fields` are a permanent copy taken from the template at creation time. */
class MaintenanceReport extends Model
{
    use LogsActivity;

    protected $fillable = [
        'number',
        'template_id',
        'form_definition',
        'template_name',
        'material_id',
        'equipment_unit_id',
        'coverage_type',
        'customer_id',
        'date',
        'problem',
        'solution',
        'notes',
        'materials_approval_status',
        'issue_voucher_id',
        'requested_materials_approval_status',
        'requested_materials_transfer_voucher_id',
        'price_quote_id',
        'created_by',
        'creator_signature_path',
        'customer_signature_path',
        'visit_id',
        'content_status',
        'foreman_note',
        'foreman_reviewed_by',
        'foreman_reviewed_at',
        'approved_by',
        'approved_at',
        'client_uuid',
        'technician_snapshot',
        'technician_pdf_path',
        'approved_pdf_path',
    ];

    protected $casts = [
        'date'                => 'date',
        'foreman_reviewed_at' => 'datetime',
        'approved_at'         => 'datetime',
        'technician_snapshot' => 'array',
        'form_definition' => 'array',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(MaintenanceReportTemplate::class, 'template_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $report) {
            if ($report->coverage_type === null && $report->equipment_unit_id) {
                $report->coverage_type = $report->equipmentUnit?->coverage_type;
            }
        });
    }

    public function getCoverageLabelAttribute(): string
    {
        return __('maintenance.coverage_'.($this->coverage_type ?: 'unknown'));
    }

    public function getCreatorSignatureUrlAttribute(): ?string
    {
        return \App\Support\FileStorage::url($this->creator_signature_path);
    }

    public function getCustomerSignatureUrlAttribute(): ?string
    {
        return \App\Support\FileStorage::url($this->customer_signature_path);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(MaintenanceReportComment::class, 'report_id')->orderBy('id');
    }

    public static function canManageDiscussion(User $user): bool
    {
        return $user->is_maintenance_manager || $user->hasAnyRole(['super-admin', 'maintenance_manager', 'maintenance_staff']);
    }

    public function canDiscuss(User $user): bool
    {
        return self::canManageDiscussion($user)
            || ($user->hasRole('maintenance_technician')
                && ((int) $this->created_by === (int) $user->id || (int) $this->visit?->created_by === (int) $user->id));
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function equipmentUnit(): BelongsTo
    {
        return $this->belongsTo(EquipmentUnit::class, 'equipment_unit_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fields(): HasMany
    {
        return $this->hasMany(MaintenanceReportField::class, 'report_id')->orderBy('order');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(MaintenanceReportMaterial::class, 'report_id');
    }

    public function materialApprovals(): HasMany
    {
        return $this->hasMany(MaintenanceReportMaterialApproval::class, 'report_id');
    }

    public function issueVoucher(): BelongsTo
    {
        return $this->belongsTo(StockVoucher::class, 'issue_voucher_id');
    }

    public function requestedMaterials(): HasMany
    {
        return $this->hasMany(MaintenanceReportRequestedMaterial::class, 'report_id');
    }

    public function requestedMaterialApprovals(): HasMany
    {
        return $this->hasMany(MaintenanceReportRequestedMaterialApproval::class, 'report_id');
    }

    public function requestedMaterialsTransferVoucher(): BelongsTo
    {
        return $this->belongsTo(StockVoucher::class, 'requested_materials_transfer_voucher_id');
    }

    public function priceQuote(): BelongsTo
    {
        return $this->belongsTo(PriceQuote::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(MaintenanceVisit::class, 'visit_id');
    }

    public function foremanReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'foreman_reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * received -> the foreman corrects and sends it on -> engineer -> the engineer approves ->
     * approved, permanently locked. Only the terminal lock is new behavior for existing reports —
     * see canEditContent().
     */
    public function sendToEngineer(User $user, ?string $note): void
    {
        $this->update([
            'content_status'      => 'engineer',
            'foreman_note'        => $note,
            'foreman_reviewed_by' => $user->id,
            'foreman_reviewed_at' => now(),
        ]);
    }

    public function approveContent(User $user): void
    {
        $this->update([
            'content_status' => 'approved',
            'approved_by'    => $user->id,
            'approved_at'    => now(),
        ]);

        $this->shareUnitSetup($user);
    }

    /**
     * Shares this report's device settings (unit phase, compressor/circuit/fan counts) with every
     * technician who opens this same unit afterward — see EquipmentUnitSetup. Only runs once the
     * report is engineer-approved, and only when it actually has config answers to share.
     */
    private function shareUnitSetup(User $user): void
    {
        if (! $this->equipment_unit_id) {
            return;
        }

        $configAnswers = $this->fields()->where('section', 'config')->pluck('answer', 'field_key')->filter()->all();

        if (empty($configAnswers)) {
            return;
        }

        EquipmentUnitSetup::updateOrCreate(
            ['equipment_unit_id' => $this->equipment_unit_id],
            ['config_answers' => $configAnswers, 'updated_by' => $user->id],
        );
    }

    public function isContentApproved(): bool
    {
        return $this->content_status === 'approved';
    }

    /**
     * The only NEW restriction the content-approval workflow adds: once a report is actually
     * approved, it's a permanent record (same ethos as MaintenanceVisit::status=='completed').
     * Before that, today's existing `maintenance.reports.edit` permission keeps working exactly
     * as it always has — nothing about editing a 'received' or 'engineer' report changes.
     */
    public function canEditContent(User $user): bool
    {
        return ! $this->isContentApproved() && $user->can('maintenance.reports.edit');
    }

    public static function nextNumber(): string
    {
        $year  = now()->format('Y');
        $count = static::whereYear('created_at', $year)->count() + 1;

        return sprintf('MR-%s-%05d', $year, $count);
    }

    /**
     * Snapshot the current approver pool into per-report decision rows and mark this report as
     * awaiting their sign-off. Called once, right after materials-used lines are saved for the
     * first time (never re-seeded on a later edit — see MaintenanceReportController).
     */
    public function seedMaterialApprovals(): void
    {
        $approverIds = MaintenanceReportMaterialApprover::pluck('user_id');

        if ($approverIds->isEmpty()) {
            return;
        }

        foreach ($approverIds as $userId) {
            $this->materialApprovals()->create(['user_id' => $userId]);
        }

        $this->update(['materials_approval_status' => 'pending']);
    }

    /** Record one approver's decision, then re-evaluate once everyone has responded. */
    public function recordMaterialDecision(User $user, string $decision, ?string $note = null): void
    {
        $approval = $this->materialApprovals()->where('user_id', $user->id)->where('decision', 'pending')->first();

        if (! $approval) {
            return;
        }

        $approval->update(['decision' => $decision, 'decided_at' => now(), 'note' => $note]);

        $this->resolveMaterialApprovalStatus($user);
    }

    private function resolveMaterialApprovalStatus(User $decidingUser): void
    {
        if ($this->materialApprovals()->where('decision', 'pending')->exists()) {
            return;
        }

        $rejected = $this->materialApprovals()->where('decision', 'rejected')->exists();

        $this->update(['materials_approval_status' => $rejected ? 'rejected' : 'approved']);

        if (! $rejected) {
            $this->createIssueVoucher($decidingUser);
        }
    }

    /**
     * Turn this report's unanimously-approved materials-used lines into a real, posted stock-issue
     * voucher. Left in 'approved' status with no
     * voucher if the warehouse doesn't actually have enough stock; nothing here is silently lost.
     */
    public function createIssueVoucher(User $user): ?StockVoucher
    {
        if ($this->issue_voucher_id || $this->materials->isEmpty()) {
            return $this->issueVoucher;
        }

        // Prefer the reporting technician's own assigned van/stock warehouse (see
        // App\Support\TechnicianWarehouse) so the issue actually draws down their real stock;
        // fall back to the main warehouse exactly as before for anyone without one assigned.
        $warehouse = $this->creator?->warehouse_id && $this->creator->warehouse?->status
            ? $this->creator->warehouse
            : Warehouse::where('is_main', true)->where('status', true)->first()
                ?? Warehouse::where('status', true)->first();

        if (! $warehouse) {
            return null;
        }

        try {
            return DB::transaction(function () use ($user, $warehouse) {
                $voucher = StockVoucher::create([
                    'type'         => 'issue',
                    'number'       => StockVoucher::nextNumber('issue'),
                    'warehouse_id' => $warehouse->id,
                    'date'         => now()->toDateString(),
                    'reference_no' => $this->number,
                    'notes'        => __('maintenance.issue_voucher_note', ['number' => $this->number]),
                    'status'       => 'draft',
                    'created_by'   => $user->id,
                ]);

                foreach ($this->materials as $item) {
                    $voucher->items()->create([
                        'material_id' => $item->material_id,
                        'quantity'    => $item->quantity,
                    ]);
                }

                $voucher->post($user);

                $this->update(['issue_voucher_id' => $voucher->id]);

                return $voucher;
            });
        } catch (\RuntimeException $e) {
            // Insufficient stock (or any other posting failure) — leave the report approved but
            // without a voucher; whoever manages the warehouse can post one manually once stock is in.
            return null;
        }
    }

    /**
     * Same seeding as seedMaterialApprovals(), for the separate "requested materials" approver pool
     * (see MaintenanceReportRequestedMaterialApprover) — releasing requested materials into the
     * technician's own stock is a distinct decision from approving what was already consumed.
     */
    public function seedRequestedMaterialApprovals(): void
    {
        $approverIds = MaintenanceReportRequestedMaterialApprover::pluck('user_id');

        if ($approverIds->isEmpty()) {
            return;
        }

        foreach ($approverIds as $userId) {
            $this->requestedMaterialApprovals()->create(['user_id' => $userId]);
        }

        $this->update(['requested_materials_approval_status' => 'pending']);
    }

    /** Record one requested-materials approver's decision, then re-evaluate once everyone has responded. */
    public function recordRequestedMaterialDecision(User $user, string $decision, ?string $note = null): void
    {
        $approval = $this->requestedMaterialApprovals()->where('user_id', $user->id)->where('decision', 'pending')->first();

        if (! $approval) {
            return;
        }

        $approval->update(['decision' => $decision, 'decided_at' => now(), 'note' => $note]);

        if ($this->requestedMaterialApprovals()->where('decision', 'pending')->exists()) {
            return;
        }

        $rejected = $this->requestedMaterialApprovals()->where('decision', 'rejected')->exists();

        $this->update(['requested_materials_approval_status' => $rejected ? 'rejected' : 'approved']);

        if (! $rejected) {
            $this->releaseRequestedMaterialsIfReady($user);
        }
    }

    /**
     * True once this report's own price quote (if it has one) has been accepted by the customer —
     * reuses PriceQuote::accepted_version_id exactly as already set by PriceQuoteController::
     * customerSelection(), no new customer-facing flow. A report never linked to a quote at all
     * (e.g. materials covered under warranty) has nothing to wait on here.
     */
    public function isRequestedMaterialsQuoteAccepted(): bool
    {
        return ! $this->price_quote_id || (bool) $this->priceQuote?->accepted_version_id;
    }

    /**
     * Both gates must be open before requested materials are actually released: the internal
     * approver pool (requested_materials_approval_status === 'approved') AND the customer having
     * accepted this report's price quote, if any. Called after either gate changes — whichever
     * happens last performs the release. Safe to call repeatedly: no-ops once a voucher exists.
     */
    public function releaseRequestedMaterialsIfReady(User $user): void
    {
        if ($this->requested_materials_approval_status === 'approved' && $this->isRequestedMaterialsQuoteAccepted()) {
            $this->createRequestedMaterialsTransferVoucher($user);
        }
    }

    /**
     * Turn this report's unanimously-approved requested-materials lines into a draft stock-transfer
     * voucher into the reporting technician's own warehouse — reuses App\Support\TechnicianWarehouse's
     * transfer-creation logic from Phase I rather than duplicating it. Left without a voucher if the
     * technician has no warehouse of their own; nothing here is silently lost.
     */
    public function createRequestedMaterialsTransferVoucher(User $user): ?StockVoucher
    {
        if ($this->requested_materials_transfer_voucher_id || $this->requestedMaterials->isEmpty() || ! $this->creator) {
            return $this->requestedMaterialsTransferVoucher;
        }

        $quantities = $this->requestedMaterials->groupBy('material_id')->map(fn ($rows) => $rows->sum('quantity'));

        $voucher = \App\Support\TechnicianWarehouse::transferToTechnician($this->creator, $quantities->all(), $this->number);

        if ($voucher) {
            $this->update(['requested_materials_transfer_voucher_id' => $voucher->id]);
        }

        return $voucher;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnlyDirty()->logAll();
    }
}
