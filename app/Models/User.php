<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $guard_name = 'web';

    protected $fillable = [
        'name',
        'name_en',
        'email',
        'password',
        'phone',
        'avatar',
        'signature_path',
        'status',
        'is_maintenance_manager',
        'last_login_at',
        'warehouse_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at'      => 'datetime',
        'last_login_at'          => 'datetime',
        'status'                 => 'boolean',
        'is_maintenance_manager' => 'boolean',
    ];

    /** This technician's own van/stock warehouse, if one has been assigned — see TechnicianWarehouse. */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Display name for the first assigned role. */
    public function getRoleLabelAttribute(): string
    {
        $role = $this->roles->first();

        return $role ? \App\Support\PermissionLabels::role($role->name) : __('settings.no_role');
    }

    /** Tailwind gradient classes for the avatar background, derived from email hash. */
    public function getAvatarGradientAttribute(): string
    {
        $gradients = [
            'from-indigo-400 to-indigo-600',
            'from-blue-400 to-blue-600',
            'from-emerald-400 to-emerald-600',
            'from-amber-400 to-amber-600',
            'from-rose-400 to-rose-600',
            'from-violet-400 to-violet-600',
            'from-cyan-400 to-teal-600',
        ];

        return $gradients[abs(crc32($this->email)) % count($gradients)];
    }

    /** English name if set, falling back to the regular name — used wherever a document is printed in English. */
    public function getLocalizedNameAttribute(): string
    {
        return app()->isLocale('en') && $this->name_en ? $this->name_en : $this->name;
    }

    public function getSignatureUrlAttribute(): ?string
    {
        return \App\Support\FileStorage::url($this->signature_path);
    }

    /** Up to two initials from the user's name. */
    public function getInitialsAttribute(): string
    {
        $words    = explode(' ', trim($this->name));
        $initials = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $initials .= mb_substr($word, 0, 1);
        }

        return $initials;
    }
}
