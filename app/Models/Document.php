<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A technical document (manual, datasheet, ...) reaching one or more equipment units via its DocumentAssignment. */
class Document extends Model
{
    use LogsActivity;

    public const PREVIEWABLE_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt'];

    // This reserved import namespace contains the verified direct-to-Bunny uploads.
    // Ordinary document uploads retain the application's configured storage disk.
    private const BUNNY_IMPORT_PATH = '#^documents/hvac-20261129/[1-9][0-9]*-[a-f0-9]{64}\.(pdf|xlsx|docx)$#D';

    protected $fillable = [
        'document_type_id',
        'name',
        'name_en',
        'language',
        'revision',
        'tags',
        'path',
        'original_name',
        'content_type',
        'size',
        'uploaded_by',
        'is_archived',
    ];

    protected $casts = [
        'is_archived' => 'boolean',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    // The legacy single-scope editor uses the first assignment. Inheritance and the
    // technician portal use all assignments; editing metadata must preserve them.
    public function assignment(): HasOne
    {
        return $this->hasOne(DocumentAssignment::class);
    }

    public function assignments()
    {
        return $this->hasMany(DocumentAssignment::class);
    }

    public function getLocalizedNameAttribute(): string
    {
        return app()->isLocale('en') && $this->name_en
            ? $this->name_en
            : $this->name;
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path ? $this->fileStorage()->url($this->path) : null;
    }

    public function fileStorage(): FilesystemAdapter
    {
        return Storage::disk(preg_match(self::BUNNY_IMPORT_PATH, $this->path ?? '')
            ? 'bunnycdn' : config('filesystems.default'));
    }

    public function getCanPreviewAttribute(): bool
    {
        if (! $this->path) return false;
        $extension = strtolower(pathinfo($this->original_name ?? $this->path, PATHINFO_EXTENSION));

        return in_array($extension, self::PREVIEWABLE_EXTENSIONS, true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnlyDirty()->logAll();
    }
}
