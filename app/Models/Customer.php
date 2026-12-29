<?php

namespace App\Models;

use App\Models\Concerns\FormatsAddressLines;
use App\Support\FileStorage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Also the Eloquent provider for the 'customer' auth guard — see config/auth.php. */
class Customer extends Authenticatable
{
    use LogsActivity, FormatsAddressLines, Notifiable;

    protected $fillable = [
        'customer_group_id',
        'code',
        'name',
        'name_en',
        'phone',
        'email',
        'address',
        'tax_number',
        'commercial_registration_path',
        'personal_id_path',
        'opening_balance',
        'shipping_address_line1',
        'shipping_address_line1_en',
        'shipping_po_box',
        'shipping_postal_code',
        'shipping_city',
        'shipping_city_en',
        'shipping_country',
        'shipping_country_en',
        'status',
        'password',
        'created_by',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:3',
        'status'          => 'boolean',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'party_id')->where('party_type', 'customer');
    }

    public function tenders(): HasMany
    {
        return $this->hasMany(Tender::class, 'party_id');
    }

    public function priceQuotes(): HasMany
    {
        return $this->hasMany(PriceQuote::class);
    }

    public function maintenanceReports(): HasMany
    {
        return $this->hasMany(MaintenanceReport::class);
    }

    public function maintenanceContracts(): HasMany
    {
        return $this->hasMany(MaintenanceContract::class);
    }

    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    public function maintenanceVisits(): HasMany
    {
        return $this->hasMany(MaintenanceVisit::class);
    }

    public function equipmentUnits(): HasMany
    {
        return $this->hasMany(EquipmentUnit::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class)->orderBy('sort_order');
    }

    public function extraFieldValues(): HasMany
    {
        return $this->hasMany(ClientExtraFieldValue::class, 'entity_id')
            ->where('entity_type', 'customer');
    }

    public function getCommercialRegistrationUrlAttribute(): ?string
    {
        return FileStorage::url($this->commercial_registration_path);
    }

    public function getPersonalIdUrlAttribute(): ?string
    {
        return FileStorage::url($this->personal_id_path);
    }

    public function getLocalizedNameAttribute(): string
    {
        return app()->isLocale('en') && $this->name_en
            ? $this->name_en
            : $this->name;
    }

    /** Stacked, locale-aware default shipping address — used to auto-fill a purchase request's shipping fields once a linked project/service call resolves this customer. */
    public function getLocalizedShippingAddressLinesAttribute(): array
    {
        return $this->addressLines(
            $this->shipping_address_line1, $this->shipping_address_line1_en,
            $this->shipping_po_box, $this->shipping_postal_code,
            $this->shipping_city, $this->shipping_city_en,
            $this->shipping_country, $this->shipping_country_en,
        );
    }

    public static function nextCode(): string
    {
        return sprintf('CUST-%05d', static::count() + 1);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnlyDirty()->logAll();
    }
}
