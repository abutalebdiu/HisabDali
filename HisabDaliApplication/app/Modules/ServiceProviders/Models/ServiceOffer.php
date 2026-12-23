<?php

namespace App\Modules\ServiceProviders\Models;

use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceProviders\Support\ProviderGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.02 A service this provider does; its prices stand in service_prices, its own visit charge here (null = the provider's). Added by hand (batch 22). */
class ServiceOffer extends Model
{
    use HasUuids;

    protected $table = 'service_offers';

    protected $guarded = ['*'];

    protected $attributes = ['is_on' => true];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'visit_paisa' => 'integer'];
    }

    /** Switched on, and its kind of service passed the checks (M81.10); whether the provider takes bookings at all is Provider::bookable(). */
    public function scopeOpen(Builder $query): Builder
    {
        return ProviderGate::offers($query->where('service_offers.is_on', true));
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class, 'service_offer_id');
    }
}
